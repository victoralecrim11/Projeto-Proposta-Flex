<?php
// ==============================================
// PROPOSTA FLEX - Criar / Editar Proposta
// ==============================================

require_once 'auth.php';
require_once 'db.php';
requireLogin();

$db     = getDB();
$userId = currentUserId();

$proposalId = (int)($_GET['id'] ?? 0);
$proposal   = null;
$items      = [];

// ── Carrega proposta existente ──────────────────────────────────────────────
if ($proposalId > 0) {
    $stmt = $db->prepare("SELECT * FROM proposals WHERE id = ? AND user_id = ?");
    $stmt->execute([$proposalId, $userId]);
    $proposal = $stmt->fetch();
    if (!$proposal) {
        setFlash('error', 'Proposta não encontrada.');
        header('Location: proposals.php');
        exit;
    }
    $stmt2 = $db->prepare("
        SELECT pi.*, p.description AS product_desc
        FROM proposal_items pi
        LEFT JOIN products p ON p.id = pi.product_id
        WHERE pi.proposal_id = ?
        ORDER BY pi.sort_order, pi.id
    ");
    $stmt2->execute([$proposalId]);
    $items = $stmt2->fetchAll();
}

// ── Próximo número ──────────────────────────────────────────────────────────
if (!$proposal) {
    $maxNum = $db->prepare("SELECT COALESCE(MAX(number), 0) + 1 FROM proposals WHERE user_id = ?");
    $maxNum->execute([$userId]);
    $nextNumber = (int)$maxNum->fetchColumn();
}

// ── Clientes e Produtos ─────────────────────────────────────────────────────
$clientsQ = $db->prepare("SELECT id, name FROM clients WHERE user_id = ? ORDER BY name");
$clientsQ->execute([$userId]);
$clients = $clientsQ->fetchAll();

$productsQ = $db->prepare("SELECT * FROM products WHERE user_id = ? ORDER BY type, description");
$productsQ->execute([$userId]);
$products = $productsQ->fetchAll();

// ── Processa o formulário ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId     = (int)($_POST['client_id'] ?? 0);
    $title        = trim($_POST['title'] ?? '');
    $status       = $_POST['status'] ?? 'rascunho';
    $proposalDate = trim($_POST['proposal_date'] ?? date('d/m/Y'));
    $followupDate = trim($_POST['followup_date'] ?? '');
    $observations = trim($_POST['observations'] ?? '');

    $proposalDateDB = $proposalDate
        ? date('Y-m-d', strtotime(str_replace('/', '-', $proposalDate)))
        : date('Y-m-d');
    $followupDateDB = $followupDate
        ? date('Y-m-d', strtotime(str_replace('/', '-', $followupDate)))
        : null;

    $errors = [];
    if (!$clientId) $errors[] = 'Selecione um cliente.';
    if (!$title)    $errors[] = 'Título é obrigatório.';

    // Processa itens
    $postedItems = $_POST['items'] ?? [];
    $cleanItems  = [];
    foreach ($postedItems as $item) {
        $desc  = trim($item['description'] ?? '');
        $qty   = (float)($item['quantity'] ?? 1);
        // Aceita "R$ 1.234,56" ou "1234.56"
        $price = preg_replace('/[^\d,]/', '', $item['unit_price'] ?? '0');
        $price = (float)str_replace(',', '.', str_replace('.', '', $price));
        $tot   = $qty * $price;
        if ($desc) {
            $cleanItems[] = [
                'product_id'  => (int)($item['product_id'] ?? 0) ?: null,
                'description' => $desc,
                'quantity'    => $qty,
                'unit_price'  => $price,
                'total_price' => $tot,
            ];
        }
    }

    $totalValue = array_sum(array_column($cleanItems, 'total_price'));

    if (empty($errors)) {
        $db->beginTransaction();
        try {
            if ($proposalId > 0) {
                $stmt = $db->prepare("
                    UPDATE proposals
                    SET client_id=?, title=?, total_value=?, status=?,
                        proposal_date=?, followup_date=?, observations=?, updated_at=NOW()
                    WHERE id=? AND user_id=?
                ");
                $stmt->execute([
                    $clientId, $title, $totalValue, $status,
                    $proposalDateDB, $followupDateDB, $observations,
                    $proposalId, $userId
                ]);
                $db->prepare("DELETE FROM proposal_items WHERE proposal_id = ?")
                   ->execute([$proposalId]);
            } else {
                $token = generateToken();
                $stmt  = $db->prepare("
                    INSERT INTO proposals
                        (user_id, client_id, number, title, total_value, status,
                         proposal_date, followup_date, observations, public_token)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $userId, $clientId, $nextNumber, $title, $totalValue,
                    $status, $proposalDateDB, $followupDateDB, $observations, $token
                ]);
                $proposalId = $db->lastInsertId();
            }

            foreach ($cleanItems as $i => $item) {
                $stmt = $db->prepare("
                    INSERT INTO proposal_items
                        (proposal_id, product_id, description, quantity, unit_price, total_price, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $proposalId, $item['product_id'], $item['description'],
                    $item['quantity'], $item['unit_price'], $item['total_price'], $i
                ]);
            }

            $db->commit();
            setFlash('success', 'Proposta salva com sucesso!');
            header('Location: proposals.php');
            exit;

        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = 'Erro ao salvar: ' . $e->getMessage();
        }
    }
}

$flash = getFlash();
$today = date('d/m/Y');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $proposal ? 'Editar Proposta' : 'Nova Proposta' ?> - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* ── Grid principal ─────────────────────────────────── */
        .edit-grid {
            display: grid;
            grid-template-columns: 1fr 300px;
            gap: 20px;
            align-items: start;
        }
        @media (max-width: 900px) {
            .edit-grid { grid-template-columns: 1fr; }
            .edit-sidebar { order: -1; }
        }

        /* ── Tabela de itens ────────────────────────────────── */
        .items-table { width: 100%; border-collapse: collapse; }
        .items-table th {
            padding: 10px 12px;
            font-size: 0.72rem;
            font-weight: 600;
            color: var(--gray-500);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-bottom: 1px solid var(--gray-200);
            background: var(--gray-50);
            text-align: left;
            white-space: nowrap;
        }
        .items-table td {
            padding: 8px 12px;
            border-bottom: 1px solid var(--gray-100);
            vertical-align: middle;
            font-size: 0.875rem;
            color: var(--gray-700);
        }
        .items-table tbody tr:hover { background: var(--gray-50); }
        .items-table tbody tr:last-child td { border-bottom: none; }

        /* Inputs readonly transparentes — aparência de texto simples */
        .item-input {
            background: transparent;
            border: none;
            padding: 0;
            font-family: 'Poppins', sans-serif;
            font-size: 0.875rem;
            color: var(--gray-700);
            width: 100%;
            cursor: default;
        }
        .item-input:focus { outline: none; }
        .item-input.w-qty   { width: 60px; }
        .item-input.w-money { width: 100px; }

        /* Ações da linha */
        .item-actions { display: flex; gap: 6px; }

        /* Rodapé da tabela: inserir + total */
        .items-footer {
            padding: 14px 20px;
            border-top: 1px solid var(--gray-100);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            background: var(--gray-50);
            border-radius: 0 0 12px 12px;
        }
        #proposal-total {
            color: var(--primary);
            font-size: 1.1rem;
            font-weight: 700;
        }
    </style>
</head>
<body>
<div class="app-layout">
    <?php include 'menu.php'; ?>

    <div class="main-content">

        <!-- Topbar -->
        <div class="topbar">
            <div class="d-flex align-center gap-2">
                <button class="hamburger" id="hamburger">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="6"  x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <span class="topbar-title">
                    <?= $proposal ? 'Editar Proposta' : 'Nova Proposta' ?>
                </span>
            </div>
            <a href="proposals.php" class="btn btn-secondary btn-sm">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" width="14" height="14">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
                Voltar
            </a>
        </div>

        <div class="page-content">

            <!-- Erros e flash -->
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom:16px">
                    <?php foreach ($errors as $e): ?>
                        <div><?= sanitize($e) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>" data-auto-dismiss>
                    <?= sanitize($flash['message']) ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="proposal-form">
                <!-- Total calculado pelo JS e enviado ao salvar -->
                <input type="hidden" name="total_value" id="total_value_input"
                       value="<?= $proposal ? $proposal['total_value'] : 0 ?>">

                <div class="edit-grid">

                    <!-- ═══════════════ COLUNA PRINCIPAL ═══════════════ -->
                    <div>

                        <!-- Dados gerais -->
                        <div class="card" style="margin-bottom:20px">
                            <div class="card-header">
                                <span class="card-title">Dados da Proposta</span>
                                <?php if ($proposal): ?>
                                    <span class="badge <?= getStatusClass($proposal['status']) ?>">
                                        <?= getStatusLabel($proposal['status']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">

                                <div class="form-row">
                                    <div class="form-group">
                                        <label class="form-label">Nº da Proposta</label>
                                        <input type="text" class="form-control" readonly
                                               style="background:var(--gray-50);color:var(--gray-500)"
                                               value="#<?= $proposal
                                                   ? str_pad($proposal['number'], 4, '0', STR_PAD_LEFT)
                                                   : str_pad($nextNumber,         4, '0', STR_PAD_LEFT) ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Cliente *</label>
                                        <select name="client_id" class="form-control" required>
                                            <option value="">Selecione...</option>
                                            <?php foreach ($clients as $cl): ?>
                                                <option value="<?= $cl['id'] ?>"
                                                    <?= ($proposal['client_id'] ?? 0) == $cl['id'] ? 'selected' : '' ?>>
                                                    <?= sanitize($cl['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label class="form-label">Título da Proposta *</label>
                                    <input type="text" name="title" class="form-control" required
                                           placeholder="Ex: Proposta de Desenvolvimento de Site"
                                           value="<?= sanitize($proposal['title'] ?? '') ?>">
                                </div>

                                <div class="form-row-3">
                                    <div class="form-group">
                                        <label class="form-label">Data da Proposta *</label>
                                        <input type="text" name="proposal_date" class="form-control"
                                               data-mask="date"
                                               placeholder="dd/mm/aaaa" required
                                               value="<?= $proposal
                                                   ? formatDate($proposal['proposal_date'])
                                                   : $today ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Data de Follow-up</label>
                                        <input type="text" name="followup_date" class="form-control"
                                               data-mask="date"
                                               placeholder="dd/mm/aaaa"
                                               value="<?= ($proposal && $proposal['followup_date'])
                                                   ? formatDate($proposal['followup_date']) : '' ?>">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-control">
                                            <?php foreach (['rascunho','enviado','aprovado','reprovado'] as $st): ?>
                                                <option value="<?= $st ?>"
                                                    <?= ($proposal['status'] ?? 'rascunho') === $st ? 'selected' : '' ?>>
                                                    <?= getStatusLabel($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- Itens da Proposta (sempre visível, nova ou existente) -->
                        <div class="card" style="margin-bottom:20px">
                            <div class="card-header">
                                <span class="card-title">Itens da Proposta</span>
                                <span style="font-size:0.78rem;color:var(--gray-400)" id="items-count-label">
                                    <?= count($items) ?> item(ns)
                                </span>
                            </div>
                            <div class="card-body" style="padding:0">

                                <div style="overflow-x:auto;-webkit-overflow-scrolling:touch">
                                    <table class="items-table">
                                        <thead>
                                            <tr>
                                                <th>Produto/Serviço</th>
                                                <th>Descrição</th>
                                                <th>Qtde</th>
                                                <th>Vlr Unit.</th>
                                                <th>Total</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="items-tbody">

                                        <?php foreach ($items as $idx => $item):
                                            $rid = $idx + 1;
                                            $productLabel = '—';
                                            if ($item['product_id']) {
                                                foreach ($products as $prod) {
                                                    if ($prod['id'] == $item['product_id']) {
                                                        $productLabel = '[' . ($prod['type'] === 'produto' ? 'Produto' : 'Serviço') . ']';
                                                        break;
                                                    }
                                                }
                                            }
                                        ?>
                                            <tr id="item-row-<?= $rid ?>">

                                                <!-- Produto: hidden para submit + span para display -->
                                                <td>
                                                    <input type="hidden"
                                                           name="items[<?= $rid ?>][product_id]"
                                                           value="<?= (int)$item['product_id'] ?>">
                                                    <span style="font-size:0.82rem;color:var(--gray-500)">
                                                        <?= $productLabel ?>
                                                    </span>
                                                </td>

                                                <!-- Descrição: input text readonly para o JS ler em openItemModal() -->
                                                <td>
                                                    <input type="text"
                                                           name="items[<?= $rid ?>][description]"
                                                           class="item-input"
                                                           value="<?= sanitize($item['description']) ?>"
                                                           readonly required>
                                                </td>

                                                <!-- Quantidade -->
                                                <td>
                                                    <input type="number"
                                                           name="items[<?= $rid ?>][quantity]"
                                                           id="item-qty-<?= $rid ?>"
                                                           class="item-input w-qty"
                                                           value="<?= (float)$item['quantity'] ?>"
                                                           min="0.001" step="0.001"
                                                           readonly>
                                                </td>

                                                <!-- Valor unitário — formatado pelo JS no DOMContentLoaded -->
                                                <td>
                                                    <input type="text"
                                                           name="items[<?= $rid ?>][unit_price]"
                                                           id="item-price-<?= $rid ?>"
                                                           class="item-input w-money"
                                                           data-value="<?= (float)$item['unit_price'] ?>"
                                                           readonly>
                                                </td>

                                                <!-- Total -->
                                                <td>
                                                    <input type="text"
                                                           name="items[<?= $rid ?>][total_price]"
                                                           id="item-total-<?= $rid ?>"
                                                           class="item-input w-money"
                                                           data-value="<?= (float)$item['total_price'] ?>"
                                                           readonly>
                                                </td>

                                                <!-- Ações da linha -->
                                                <td>
                                                    <div class="item-actions">
                                                        <button type="button"
                                                                class="btn btn-secondary btn-sm btn-icon"
                                                                onclick="openItemModal(<?= $rid ?>)"
                                                                title="Editar item">
                                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                                 viewBox="0 0 24 24" fill="none"
                                                                 stroke="currentColor" stroke-width="2"
                                                                 width="12" height="12">
                                                                <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>
                                                                <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                                            </svg>
                                                        </button>
                                                        <button type="button"
                                                                class="btn btn-danger btn-sm btn-icon"
                                                                onclick="removeItem(<?= $rid ?>)"
                                                                title="Remover item">
                                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                                 viewBox="0 0 24 24" fill="none"
                                                                 stroke="currentColor" stroke-width="2"
                                                                 width="12" height="12">
                                                                <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>

                                        </tbody>
                                    </table>
                                </div>

                                <!-- Rodapé: Inserir Item + Total -->
                                <div class="items-footer">
                                    <button type="button" class="btn btn-secondary btn-sm"
                                            onclick="openItemModal()">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                             fill="none" stroke="currentColor" stroke-width="2"
                                             width="14" height="14">
                                            <line x1="12" y1="5"  x2="12" y2="19"/>
                                            <line x1="5"  y1="12" x2="19" y2="12"/>
                                        </svg>
                                        Inserir Item
                                    </button>
                                    <div style="font-size:0.9rem;font-weight:600;color:var(--gray-700)">
                                        Total:
                                        <span id="proposal-total">
                                            <?= formatMoney((float)($proposal['total_value'] ?? 0)) ?>
                                        </span>
                                    </div>
                                </div>

                            </div>
                        </div><!-- /card itens -->

                        <!-- Observações -->
                        <div class="card">
                            <div class="card-header">
                                <span class="card-title">Observações</span>
                            </div>
                            <div class="card-body">
                                <div class="form-group" style="margin-bottom:0">
                                    <textarea name="observations" class="form-control"
                                              rows="4"
                                              placeholder="Condições de pagamento, validade da proposta..."
                                    ><?= sanitize($proposal['observations'] ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                    </div><!-- /coluna principal -->

                    <!-- ═══════════════ SIDEBAR ═══════════════ -->
                    <div class="edit-sidebar">
                        <div class="card">
                            <div class="card-header">
                                <span class="card-title">Ações</span>
                            </div>
                            <div class="card-body" style="display:flex;flex-direction:column;gap:10px">

                                <button type="submit" class="btn btn-primary"
                                        style="justify-content:center">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                         fill="none" stroke="currentColor" stroke-width="2"
                                         width="15" height="15">
                                        <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/>
                                        <polyline points="17 21 17 13 7 13 7 21"/>
                                        <polyline points="7 3 7 8 15 8"/>
                                    </svg>
                                    Salvar Proposta
                                </button>

                                <?php if ($proposal): ?>
                                    <a href="proposal_view.php?token=<?= $proposal['public_token'] ?>"
                                       target="_blank"
                                       class="btn btn-secondary" style="justify-content:center">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                             fill="none" stroke="currentColor" stroke-width="2"
                                             width="15" height="15">
                                            <path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/>
                                            <polyline points="15 3 21 3 21 9"/>
                                            <line x1="10" y1="14" x2="21" y2="3"/>
                                        </svg>
                                        Ver Link Público
                                    </a>

                                    <button type="button"
                                            class="btn btn-secondary"
                                            style="justify-content:center"
                                            onclick="copyLink('<?= APP_URL ?>/proposal_view.php?token=<?= $proposal['public_token'] ?>', this)">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                             fill="none" stroke="currentColor" stroke-width="2"
                                             width="15" height="15">
                                            <rect x="9" y="9" width="13" height="13" rx="2" ry="2"/>
                                            <path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/>
                                        </svg>
                                        <span>Copiar Link</span>
                                    </button>
                                <?php endif; ?>

                                <a href="proposals.php" class="btn btn-secondary"
                                   style="justify-content:center">Cancelar</a>

                            </div>
                        </div>

                        <?php if ($proposal): ?>
                        <div class="card" style="margin-top:14px">
                            <div class="card-header">
                                <span class="card-title">Link Público</span>
                            </div>
                            <div class="card-body" style="padding:14px">
                                <p class="text-muted"
                                   style="font-size:0.74rem;word-break:break-all;line-height:1.6;margin:0">
                                    <?= APP_URL ?>/proposal_view.php?token=<?= $proposal['public_token'] ?>
                                </p>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div><!-- /sidebar -->

                </div><!-- /edit-grid -->
            </form>

        </div><!-- /page-content -->
    </div><!-- /main-content -->
</div><!-- /app-layout -->

<!-- ═══════════════════════════════════════════════════════════════
     MODAL DE ITEM
     Controlado pelo script.js:
       openItemModal(rowId?)  — novo item (null) ou edição (id da linha)
       closeItemModal()       — fecha o modal
       saveItemFromModal()    — valida e insere/atualiza linha na tabela
       onModalProductChange() — auto-preenche desc/preço ao trocar produto
════════════════════════════════════════════════════════════════ -->
<div class="modal-overlay" id="item-modal">
    <div class="modal" style="max-width:480px">
        <div class="modal-header">
            <span class="modal-title" id="modal-item-title">Novo Item</span>
            <button type="button" class="modal-close" onclick="closeItemModal()">&times;</button>
        </div>
        <div class="modal-body">

            <div class="form-group">
                <label class="form-label">Produto / Serviço</label>
                <select id="modal-product" class="form-control" onchange="onModalProductChange()">
                    <option value="">— Selecione (opcional) —</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>"
                                data-price="<?= (float)$p['price'] ?>"
                                data-desc="<?= sanitize($p['description']) ?>">
                            [<?= $p['type'] === 'produto' ? 'Produto' : 'Serviço' ?>]
                            <?= sanitize($p['description']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Descrição do Item *</label>
                <input type="text" id="modal-desc" class="form-control"
                       placeholder="Ex: Instalação de Ar Condicionado">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Quantidade</label>
                    <input type="number" id="modal-qty" class="form-control"
                           value="1" min="0.001" step="0.001" placeholder="1">
                </div>
                <div class="form-group">
                    <label class="form-label">Valor Unitário</label>
                    <!-- data-mask="money": o script.js já aplica setMoneyValue neste campo via DOMContentLoaded -->
                    <input type="text" id="modal-price" class="form-control"
                           placeholder="R$ 0,00" data-mask="money">
                </div>
            </div>

        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeItemModal()">
                Cancelar
            </button>
            <button type="button" class="btn btn-primary" id="modal-save-btn"
                    onclick="saveItemFromModal()">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" width="14" height="14">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
                Adicionar Item
            </button>
        </div>
    </div>
</div>

<script src="script.js"></script>
<script>
// ── itemCount: definido antes do DOMContentLoaded para IDs únicos ───────────
itemCount = <?= count($items) ?>;

// ── Controle do modal de item ────────────────────────────────────────────────
var _editingRowId = null;

function openItemModal(rowId) {
    _editingRowId = rowId || null;
    var modal = document.getElementById('item-modal');
    var title = document.getElementById('modal-item-title');
    var saveBtn = document.getElementById('modal-save-btn');

    if (rowId) {
        title.textContent = 'Editar Item';
        if (saveBtn) saveBtn.textContent = 'Salvar Alterações';

        var row = document.getElementById('item-row-' + rowId);
        if (!row) return;

        var productInput = row.querySelector('input[name="items[' + rowId + '][product_id]"]');
        var descInput    = row.querySelector('input[name="items[' + rowId + '][description]"]');
        var qtyInput     = row.querySelector('input[name="items[' + rowId + '][quantity]"]');
        var priceInput   = row.querySelector('input[name="items[' + rowId + '][unit_price]"]');

        document.getElementById('modal-product').value = productInput ? productInput.value : '';
        document.getElementById('modal-desc').value    = descInput    ? descInput.value    : '';
        document.getElementById('modal-qty').value     = qtyInput     ? qtyInput.value     : '1';
        setMoneyValue(document.getElementById('modal-price'), priceInput ? getMoneyValue(priceInput) : 0);
    } else {
        title.textContent = 'Novo Item';
        if (saveBtn) saveBtn.textContent = 'Adicionar Item';
        document.getElementById('modal-product').value = '';
        document.getElementById('modal-desc').value    = '';
        document.getElementById('modal-qty').value     = '1';
        setMoneyValue(document.getElementById('modal-price'), 0);
    }

    modal.classList.add('active');
    setTimeout(function () { document.getElementById('modal-desc').focus(); }, 100);
}

function closeItemModal() {
    document.getElementById('item-modal').classList.remove('active');
    _editingRowId = null;
}

function onModalProductChange() {
    var select = document.getElementById('modal-product');
    var opt    = select.options[select.selectedIndex];
    if (opt && opt.value) {
        document.getElementById('modal-desc').value = opt.getAttribute('data-desc') || '';
        setMoneyValue(document.getElementById('modal-price'), parseFloat(opt.getAttribute('data-price')) || 0);
    }
}

function saveItemFromModal() {
    var desc  = document.getElementById('modal-desc').value.trim();
    var qty   = parseFloat(document.getElementById('modal-qty').value) || 1;
    var price = getMoneyValue(document.getElementById('modal-price'));
    var total = qty * price;
    var productId = document.getElementById('modal-product').value;

    if (!desc) {
        alert('Descrição do item é obrigatória.');
        document.getElementById('modal-desc').focus();
        return;
    }

    if (_editingRowId) {
        // ── Atualiza linha existente ──
        var row = document.getElementById('item-row-' + _editingRowId);
        if (!row) return;

        var rid = _editingRowId;
        row.querySelector('input[name="items[' + rid + '][product_id]"]').value = productId;
        row.querySelector('input[name="items[' + rid + '][description]"]').value = desc;
        row.querySelector('input[name="items[' + rid + '][quantity]"]').value    = qty;

        var priceEl = row.querySelector('input[name="items[' + rid + '][unit_price]"]');
        var totalEl = document.getElementById('item-total-' + rid);
        if (priceEl) setMoneyValue(priceEl, price);
        if (totalEl) setMoneyValue(totalEl, total);

        // Atualiza label de produto
        var span = row.querySelector('td:first-child span');
        if (span) {
            var opt = document.getElementById('modal-product');
            span.textContent = opt.value
                ? opt.options[opt.selectedIndex].textContent.trim()
                : '—';
        }
    } else {
        // ── Insere nova linha ──
        itemCount++;
        var rid  = itemCount;
        var tbody = document.getElementById('items-tbody');

        var productLabel = '—';
        var sel = document.getElementById('modal-product');
        if (sel.value) productLabel = sel.options[sel.selectedIndex].textContent.trim();

        var tr = document.createElement('tr');
        tr.id  = 'item-row-' + rid;
        tr.innerHTML =
            '<td>' +
                '<input type="hidden" name="items[' + rid + '][product_id]" value="' + _esc(productId) + '">' +
                '<span style="font-size:0.82rem;color:var(--gray-500)">' + _esc(productLabel) + '</span>' +
            '</td>' +
            '<td>' +
                '<input type="text" name="items[' + rid + '][description]" class="item-input"' +
                ' value="' + _esc(desc) + '" readonly required>' +
            '</td>' +
            '<td>' +
                '<input type="number" name="items[' + rid + '][quantity]"' +
                ' id="item-qty-' + rid + '" class="item-input w-qty"' +
                ' value="' + qty + '" min="0.001" step="0.001" readonly>' +
            '</td>' +
            '<td>' +
                '<input type="text" name="items[' + rid + '][unit_price]"' +
                ' id="item-price-' + rid + '" class="item-input w-money" readonly>' +
            '</td>' +
            '<td>' +
                '<input type="text" name="items[' + rid + '][total_price]"' +
                ' id="item-total-' + rid + '" class="item-input w-money" readonly>' +
            '</td>' +
            '<td>' +
                '<div class="item-actions">' +
                    '<button type="button" class="btn btn-secondary btn-sm btn-icon"' +
                    ' onclick="openItemModal(' + rid + ')" title="Editar item">' +
                        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' +
                        ' stroke="currentColor" stroke-width="2" width="12" height="12">' +
                            '<path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>' +
                            '<path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>' +
                        '</svg>' +
                    '</button>' +
                    '<button type="button" class="btn btn-danger btn-sm btn-icon"' +
                    ' onclick="removeItem(' + rid + ')" title="Remover item">' +
                        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"' +
                        ' stroke="currentColor" stroke-width="2" width="12" height="12">' +
                            '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>' +
                        '</svg>' +
                    '</button>' +
                '</div>' +
            '</td>';

        tbody.appendChild(tr);

        // Aplica máscaras monetárias nos novos inputs
        setMoneyValue(document.getElementById('item-price-' + rid), price);
        setMoneyValue(document.getElementById('item-total-' + rid), total);
    }

    updateProposalTotal();
    updateItemsLabel();
    closeItemModal();
}

// ── Remove item e atualiza totais/contador ───────────────────────────────────
function removeItem(rowId) {
    var row = document.getElementById('item-row-' + rowId);
    if (row) row.remove();
    updateProposalTotal();
    updateItemsLabel();
}

// ── Atualiza total da proposta ───────────────────────────────────────────────
function updateProposalTotal() {
    var total = 0;
    document.querySelectorAll('[id^="item-total-"]').forEach(function (el) {
        total += getMoneyValue(el);
    });
    var display = document.getElementById('proposal-total');
    if (display) {
        display.textContent = 'R$ ' + total.toFixed(2)
            .replace('.', ',')
            .replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
    }
    var hidden = document.getElementById('total_value_input');
    if (hidden) hidden.value = total.toFixed(2);
}

// ── Contador de itens no cabeçalho do card ───────────────────────────────────
function updateItemsLabel() {
    var label = document.getElementById('items-count-label');
    if (!label) return;
    var count = document.querySelectorAll('#items-tbody tr[id^="item-row-"]').length;
    label.textContent = count + ' item' + (count === 1 ? '' : 's');
}

// ── Escape HTML para inserção segura ────────────────────────────────────────
function _esc(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

// ── Copiar link público ──────────────────────────────────────────────────────
function copyLink(url, btn) {
    var span = btn.querySelector('span');
    var orig = span ? span.textContent : btn.textContent;
    var done = function () {
        if (span) span.textContent = '✓ Copiado!';
        else btn.textContent = '✓ Copiado!';
        btn.style.color = 'var(--secondary)';
        setTimeout(function () {
            if (span) span.textContent = orig;
            else btn.textContent = orig;
            btn.style.color = '';
        }, 2000);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done).catch(function () { _fbCopy(url); done(); });
    } else { _fbCopy(url); done(); }
}
function _fbCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
}

// ── Inicialização após DOM pronto ────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    // Formata valores monetários dos itens existentes (readonly, sem data-mask)
    <?php foreach ($items as $idx => $item): $rid = $idx + 1; ?>
    (function () {
        var p = document.getElementById('item-price-<?= $rid ?>');
        var t = document.getElementById('item-total-<?= $rid ?>');
        if (p) setMoneyValue(p, <?= (float)$item['unit_price'] ?>);
        if (t) setMoneyValue(t, <?= (float)$item['total_price'] ?>);
    })();
    <?php endforeach; ?>

    updateProposalTotal();
    updateItemsLabel();
});
</script>
</body>
</html>