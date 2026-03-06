<?php
// ==============================================
// PROPOSTA FLEX - Clientes
// ==============================================

require_once 'auth.php';
require_once 'db.php';
requireLogin();

$db     = getDB();
$userId = currentUserId();

// ── Salvar / Atualizar ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if (!$name) {
            setFlash('error', 'Nome do cliente é obrigatório.');
        } else {
            if ($id > 0) {
                $stmt = $db->prepare("UPDATE clients SET name=?, phone=?, email=?, updated_at=NOW() WHERE id=? AND user_id=?");
                $stmt->execute([$name, $phone, $email, $id, $userId]);
                setFlash('success', 'Cliente atualizado com sucesso!');
            } else {
                $stmt = $db->prepare("INSERT INTO clients (user_id, name, phone, email) VALUES (?, ?, ?, ?)");
                $stmt->execute([$userId, $name, $phone, $email]);
                setFlash('success', 'Cliente cadastrado com sucesso!');
            }
        }
        header('Location: clients.php');
        exit;
    }
}

// ── Excluir ─────────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id    = (int)$_GET['delete'];
    $check = $db->prepare("SELECT COUNT(*) FROM proposals WHERE client_id = ? AND user_id = ?");
    $check->execute([$id, $userId]);
    if ($check->fetchColumn() > 0) {
        setFlash('error', 'Não é possível excluir: este cliente possui propostas cadastradas.');
    } else {
        $db->prepare("DELETE FROM clients WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
        setFlash('success', 'Cliente excluído com sucesso!');
    }
    header('Location: clients.php');
    exit;
}

// ── Pré-carregar edição ─────────────────────────────────────────────────────
$editClient = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM clients WHERE id = ? AND user_id = ?");
    $stmt->execute([(int)$_GET['edit'], $userId]);
    $editClient = $stmt->fetch();
}

// ── Listar clientes com estatísticas ───────────────────────────────────────
$search = trim($_GET['search'] ?? '');

$query = "
    SELECT
        c.*,
        COUNT(p.id) AS total_proposals,
        COALESCE(SUM(CASE WHEN p.status = 'aprovado' THEN p.total_value ELSE 0 END), 0) AS approved_value
    FROM clients c
    LEFT JOIN proposals p ON p.client_id = c.id AND p.user_id = c.user_id
    WHERE c.user_id = ?
";
$params = [$userId];
if ($search) {
    $query  .= " AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)";
    $params  = array_merge($params, ["%$search%", "%$search%", "%$search%"]);
}
$query .= " GROUP BY c.id ORDER BY c.name ASC";

$stmt    = $db->prepare($query);
$stmt->execute($params);
$clients = $stmt->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* ── Filtros ──────────────────────────────────────── */
        .filters-card {
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 18px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .search-wrap {
            position: relative;
        }
        .search-wrap svg {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            pointer-events: none;
        }
        .search-wrap input { padding-left: 36px; }

        .filter-actions {
            display: flex;
            gap: 8px;
        }
        .filter-actions .btn { flex: 1; justify-content: center; }

        /* ── Tabela desktop ───────────────────────────────── */
        .proposals-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--primary-light);
            color: var(--primary);
            border-radius: 20px;
            padding: 3px 14px;
            font-size: 0.8rem;
            font-weight: 600;
            min-width: 36px;
        }
        .proposals-pill.zero { background: var(--gray-100); color: var(--gray-400); }
        .approved-value      { font-weight: 600; color: var(--secondary-dark); }
        .approved-value.zero { color: var(--gray-400); font-weight: 400; }

        .table-footer {
            padding: 12px 20px;
            border-top: 1px solid var(--gray-100);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            background: var(--gray-50);
            border-radius: 0 0 12px 12px;
        }

        /* ── Cards mobile ─────────────────────────────────── */
        .clients-cards { display: none; flex-direction: column; gap: 12px; }

        .client-card {
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 16px;
        }
        .client-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
            gap: 8px;
        }
        .client-card-name {
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-900);
            line-height: 1.3;
        }
        .client-card-approved {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--secondary-dark);
            white-space: nowrap;
        }
        .client-card-approved.zero { color: var(--gray-400); font-weight: 500; }

        .client-card-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px 16px;
            margin-bottom: 14px;
        }
        .client-card-field {}
        .client-card-label {
            font-size: 0.68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--gray-400);
            margin-bottom: 2px;
        }
        .client-card-value {
            font-size: 0.875rem;
            color: var(--gray-700);
            font-weight: 500;
        }
        .client-card-value.muted { color: var(--gray-400); font-weight: 400; }

        .client-card-actions {
            display: flex;
            gap: 8px;
            padding-top: 12px;
            border-top: 1px solid var(--gray-100);
        }
        .client-card-actions .btn { flex: 1; justify-content: center; font-size: 0.8rem; }

        /* ── Rodapé mobile ────────────────────────────────── */
        .mobile-footer {
            display: none;
            margin-top: 4px;
            padding: 12px 16px;
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--secondary-dark);
            text-align: right;
        }

        /* ── Responsivo ───────────────────────────────────── */
        @media (max-width: 768px) {
            .table-desktop { display: none !important; }
            .clients-cards { display: flex; }
            .mobile-footer  { display: block; }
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
                <span class="topbar-title">Clientes</span>
            </div>
            <button class="btn btn-primary btn-sm"
                    data-modal-open="modal-client"
                    onclick="resetClientForm()">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.5" width="14" height="14">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5"  y1="12" x2="19" y2="12"/>
                </svg>
                Novo Cliente
            </button>
        </div>

        <div class="page-content">

            <!-- Flash -->
            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>" data-auto-dismiss>
                    <?= sanitize($flash['message']) ?>
                </div>
            <?php endif; ?>

            <!-- Filtros -->
            <form method="GET" class="filters-card">
                <div class="search-wrap">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                         viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" name="search" class="form-control"
                           placeholder="Buscar por nome, e-mail ou telefone..."
                           value="<?= sanitize($search) ?>">
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" width="14" height="14">
                            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                        </svg>
                        Filtrar
                    </button>
                    <?php if ($search): ?>
                    <a href="clients.php" class="btn btn-secondary btn-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" width="14" height="14">
                            <line x1="18" y1="6"  x2="6"  y2="18"/>
                            <line x1="6"  y1="6"  x2="18" y2="18"/>
                        </svg>
                        Limpar
                    </a>
                    <?php endif; ?>
                </div>
            </form>

            <!-- ══════════ TABELA (desktop ≥ 769px) ══════════ -->
            <div class="card table-desktop">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Telefone</th>
                                <th>E-mail</th>
                                <th style="text-align:center">Propostas</th>
                                <th style="text-align:right">Valor Aprovado</th>
                                <th style="text-align:center">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($clients)): ?>
                                <tr>
                                    <td colspan="6">
                                        <div class="empty-state">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                                 fill="none" stroke="currentColor" stroke-width="1.5">
                                                <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>
                                                <circle cx="9" cy="7" r="4"/>
                                            </svg>
                                            <p>Nenhum cliente encontrado</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($clients as $c): ?>
                                <tr>
                                    <td><strong style="color:var(--gray-900)"><?= sanitize($c['name']) ?></strong></td>
                                    <td><?= $c['phone'] ? formatPhone($c['phone']) : '<span class="text-muted">—</span>' ?></td>
                                    <td><?= $c['email'] ? sanitize($c['email']) : '<span class="text-muted">—</span>' ?></td>
                                    <td style="text-align:center">
                                        <span class="proposals-pill <?= (int)$c['total_proposals'] === 0 ? 'zero' : '' ?>">
                                            <?= (int)$c['total_proposals'] ?>
                                        </span>
                                    </td>
                                    <td style="text-align:right">
                                        <span class="approved-value <?= (float)$c['approved_value'] == 0 ? 'zero' : '' ?>">
                                            <?= formatMoney((float)$c['approved_value']) ?>
                                        </span>
                                    </td>
                                    <td style="text-align:center">
                                        <div class="table-actions" style="justify-content:center">
                                            <a href="clients.php?edit=<?= $c['id'] ?>"
                                               class="btn btn-secondary btn-sm"
                                               data-modal-open="modal-client"
                                               onclick="fillEditForm(<?= htmlspecialchars(json_encode($c)) ?>)">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>
                                                    <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                                </svg>
                                                Editar
                                            </a>
                                            <button onclick="confirmDelete('clients.php?delete=<?= $c['id'] ?>',
                                                        'Deseja excluir o cliente <?= sanitize(addslashes($c['name'])) ?>?')"
                                                    class="btn btn-danger btn-sm">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>
                                                </svg>
                                                Excluir
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (!empty($clients)):
                    $totalApproved = array_sum(array_column($clients, 'approved_value'));
                ?>
                <div class="table-footer">
                    <span class="text-muted" style="display:flex;align-items:center;gap:5px">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 00-3-3.87"/>
                            <path d="M16 3.13a4 4 0 010 7.75"/>
                        </svg>
                        <?= count($clients) ?> cliente(s)<?= $search ? ' encontrado(s)' : '' ?>
                    </span>
                    <span style="font-size:0.82rem;font-weight:600;color:var(--secondary-dark)">
                        Total aprovado: <?= formatMoney((float)$totalApproved) ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>

            <!-- ══════════ CARDS (mobile ≤ 768px) ══════════ -->
            <div class="clients-cards">

                <?php if (empty($clients)): ?>
                    <div class="client-card" style="text-align:center;padding:40px 16px">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.5"
                             style="width:40px;height:40px;color:var(--gray-300);margin:0 auto 12px;display:block">
                            <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                        </svg>
                        <p style="color:var(--gray-400);margin:0">Nenhum cliente encontrado</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($clients as $c): ?>
                    <div class="client-card">

                        <!-- Nome + Valor aprovado -->
                        <div class="client-card-header">
                            <div class="client-card-name"><?= sanitize($c['name']) ?></div>
                            <div class="client-card-approved <?= (float)$c['approved_value'] == 0 ? 'zero' : '' ?>">
                                <?= formatMoney((float)$c['approved_value']) ?>
                            </div>
                        </div>

                        <!-- Grid de campos -->
                        <div class="client-card-grid">
                            <div class="client-card-field">
                                <div class="client-card-label">Telefone</div>
                                <div class="client-card-value <?= $c['phone'] ? '' : 'muted' ?>">
                                    <?= $c['phone'] ? formatPhone($c['phone']) : '—' ?>
                                </div>
                            </div>
                            <div class="client-card-field">
                                <div class="client-card-label">E-mail</div>
                                <div class="client-card-value <?= $c['email'] ? '' : 'muted' ?>"
                                     style="word-break:break-all">
                                    <?= $c['email'] ? sanitize($c['email']) : '—' ?>
                                </div>
                            </div>
                            <div class="client-card-field">
                                <div class="client-card-label">Propostas</div>
                                <div class="client-card-value">
                                    <span class="proposals-pill <?= (int)$c['total_proposals'] === 0 ? 'zero' : '' ?>">
                                        <?= (int)$c['total_proposals'] ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Botões de ação -->
                        <div class="client-card-actions">
                            <a href="clients.php?edit=<?= $c['id'] ?>"
                               class="btn btn-secondary btn-sm"
                               data-modal-open="modal-client"
                               onclick="fillEditForm(<?= htmlspecialchars(json_encode($c)) ?>)">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>
                                    <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                </svg>
                                Editar
                            </a>
                            <button onclick="confirmDelete('clients.php?delete=<?= $c['id'] ?>',
                                        'Deseja excluir o cliente <?= sanitize(addslashes($c['name'])) ?>?')"
                                    class="btn btn-danger btn-sm">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>
                                </svg>
                                Excluir
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div><!-- /clients-cards -->

            <!-- Rodapé mobile -->
            <?php if (!empty($clients)):
                $totalApproved = $totalApproved ?? array_sum(array_column($clients, 'approved_value'));
            ?>
            <div class="mobile-footer">
                <?= count($clients) ?> cliente(s) &nbsp;·&nbsp; Total aprovado: <?= formatMoney((float)$totalApproved) ?>
            </div>
            <?php endif; ?>

        </div><!-- /page-content -->
    </div><!-- /main-content -->
</div><!-- /app-layout -->

<!-- ══════════════ Modal Novo / Editar Cliente ══════════════ -->
<div class="modal-overlay" id="modal-client">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title" id="modal-client-title">Novo Cliente</span>
            <button class="modal-close" data-modal-close>✕</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="client-id" value="0">

                <div class="form-group">
                    <label class="form-label">Nome *</label>
                    <input type="text" name="name" id="client-name" class="form-control"
                           placeholder="Nome completo do cliente" required autofocus>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Telefone</label>
                        <input type="text" name="phone" id="client-phone" class="form-control"
                               data-mask="phone" placeholder="(11) 99999-9999">
                    </div>
                    <div class="form-group">
                        <label class="form-label">E-mail</label>
                        <input type="email" name="email" id="client-email" class="form-control"
                               placeholder="email@exemplo.com">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2" width="14" height="14">
                        <line x1="18" y1="6" x2="6" y2="18"/>
                        <line x1="6"  y1="6" x2="18" y2="18"/>
                    </svg>
                    Cancelar
                </button>
                <button type="submit" class="btn btn-primary">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2" width="14" height="14">
                        <path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    Salvar Cliente
                </button>
            </div>
        </form>
    </div>
</div>

<script src="script.js"></script>
<script>
function resetClientForm() {
    document.getElementById('modal-client-title').textContent = 'Novo Cliente';
    document.getElementById('client-id').value    = '0';
    document.getElementById('client-name').value  = '';
    document.getElementById('client-email').value = '';
    document.getElementById('client-phone').value = '';
}

function fillEditForm(client) {
    document.getElementById('modal-client-title').textContent = 'Editar Cliente';
    document.getElementById('client-id').value    = client.id;
    document.getElementById('client-name').value  = client.name;
    document.getElementById('client-email').value = client.email  || '';
    const phoneEl = document.getElementById('client-phone');
    phoneEl.value = client.phone || '';
    if (phoneEl.value) maskPhone(phoneEl);
}

<?php if ($editClient): ?>
fillEditForm(<?= json_encode($editClient) ?>);
document.getElementById('modal-client').classList.add('active');
<?php endif; ?>
</script>
</body>
</html>