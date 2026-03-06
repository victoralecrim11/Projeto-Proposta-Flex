<?php
// ==============================================
// PROPOSTA FLEX - Produtos e Serviços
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
        $type  = $_POST['type'] ?? 'produto';
        $desc  = trim($_POST['description'] ?? '');
        $price = preg_replace('/[^\d,]/', '', $_POST['price'] ?? '0');
        $price = (float)str_replace(',', '.', str_replace('.', '', $price));

        if (!$desc) {
            setFlash('error', 'Descrição é obrigatória.');
        } else {
            if ($id > 0) {
                $stmt = $db->prepare("UPDATE products SET type=?, description=?, price=?, updated_at=NOW() WHERE id=? AND user_id=?");
                $stmt->execute([$type, $desc, $price, $id, $userId]);
                setFlash('success', 'Item atualizado com sucesso!');
            } else {
                $stmt = $db->prepare("INSERT INTO products (user_id, type, description, price) VALUES (?, ?, ?, ?)");
                $stmt->execute([$userId, $type, $desc, $price]);
                setFlash('success', 'Item cadastrado com sucesso!');
            }
        }
        header('Location: products.php');
        exit;
    }
}

// ── Excluir ─────────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $db->prepare("DELETE FROM products WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
    setFlash('success', 'Item excluído com sucesso!');
    header('Location: products.php');
    exit;
}

// ── Listar ──────────────────────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$type   = $_GET['type'] ?? '';

$query  = "SELECT * FROM products WHERE user_id = ?";
$params = [$userId];
if ($search) { $query .= " AND description LIKE ?"; $params[] = "%$search%"; }
if ($type)   { $query .= " AND type = ?";           $params[] = $type; }
$query .= " ORDER BY type, description ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$products = $stmt->fetchAll();

$flash = getFlash();

$totalProdutos = count(array_filter($products, fn($p) => $p['type'] === 'produto'));
$totalServicos = count(array_filter($products, fn($p) => $p['type'] === 'servico'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produtos e Serviços - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
    <style>
        /* ── Filtros ────────────────────────────────────────── */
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
        .search-wrap { position: relative; }
        .search-wrap svg {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--gray-400);
            pointer-events: none;
        }
        .search-wrap input { padding-left: 36px; }

        .filter-actions { display: flex; gap: 8px; }
        .filter-actions .btn { flex: 1; justify-content: center; }

        /* ── Rodapé da tabela ───────────────────────────────── */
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
            font-size: 0.82rem;
        }

        /* ── Cards mobile ───────────────────────────────────── */
        .products-cards { display: none; flex-direction: column; gap: 12px; }

        .product-card {
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 16px;
        }
        .product-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 10px;
        }
        .product-card-desc {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--gray-900);
            line-height: 1.4;
            flex: 1;
        }
        .product-card-price {
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-900);
            white-space: nowrap;
        }
        .product-card-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }
        .product-card-date {
            font-size: 0.78rem;
            color: var(--gray-400);
        }
        .product-card-actions {
            display: flex;
            gap: 8px;
            padding-top: 12px;
            border-top: 1px solid var(--gray-100);
        }
        .product-card-actions .btn { flex: 1; justify-content: center; }

        /* ── Rodapé mobile ──────────────────────────────────── */
        .mobile-footer {
            display: none;
            margin-top: 4px;
            padding: 12px 16px;
            background: #fff;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
        }
        .mobile-footer-inner {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 0.82rem;
        }

        /* ── Breakpoint ─────────────────────────────────────── */
        @media (max-width: 768px) {
            .table-desktop  { display: none !important; }
            .products-cards { display: flex; }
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
                <span class="topbar-title">Produtos e Serviços</span>
            </div>
            <button class="btn btn-primary btn-sm"
                    data-modal-open="modal-product"
                    onclick="resetProductForm()">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.5" width="14" height="14">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5"  y1="12" x2="19" y2="12"/>
                </svg>
                Novo Item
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
                           placeholder="Buscar por descrição..."
                           value="<?= sanitize($search) ?>">
                </div>

                <select name="type" class="form-control">
                    <option value="">Todos os tipos</option>
                    <option value="produto" <?= $type === 'produto' ? 'selected' : '' ?>>Produto</option>
                    <option value="servico" <?= $type === 'servico' ? 'selected' : '' ?>>Serviço</option>
                </select>

                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" width="14" height="14">
                            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                        </svg>
                        Filtrar
                    </button>
                    <?php if ($search || $type): ?>
                    <a href="products.php" class="btn btn-secondary btn-sm">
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
                                <th>Tipo</th>
                                <th>Descrição</th>
                                <th>Valor</th>
                                <th>Cadastrado em</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="5">
                                        <div class="empty-state">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                                 fill="none" stroke="currentColor" stroke-width="1.5">
                                                <rect x="2" y="7" width="20" height="14" rx="2"/>
                                                <path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>
                                            </svg>
                                            <p>Nenhum item encontrado</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $p): ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= $p['type'] === 'produto' ? 'status-sent' : 'status-approved' ?>">
                                            <?= $p['type'] === 'produto' ? 'Produto' : 'Serviço' ?>
                                        </span>
                                    </td>
                                    <td><?= sanitize($p['description']) ?></td>
                                    <td><strong><?= formatMoney((float)$p['price']) ?></strong></td>
                                    <td><?= formatDate($p['created_at']) ?></td>
                                    <td>
                                        <div class="table-actions">
                                            <button onclick="fillProductForm(<?= htmlspecialchars(json_encode($p)) ?>)"
                                                    class="btn btn-secondary btn-sm"
                                                    data-modal-open="modal-product">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                    <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>
                                                    <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                                </svg>
                                                Editar
                                            </button>
                                            <button onclick="confirmDelete('products.php?delete=<?= $p['id'] ?>', 'Deseja excluir este item?')"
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

                <?php if (!empty($products)): ?>
                <div class="table-footer">
                    <span class="text-muted" style="display:flex;align-items:center;gap:6px">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"/>
                            <path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>
                        </svg>
                        <?= count($products) ?> item(ns) encontrado(s)
                    </span>
                    <div style="display:flex;gap:16px;align-items:center">
                        <span style="display:flex;align-items:center;gap:5px">
                            <span class="badge status-sent" style="font-size:0.7rem">Produto</span>
                            <strong><?= $totalProdutos ?></strong>
                        </span>
                        <span style="display:flex;align-items:center;gap:5px">
                            <span class="badge status-approved" style="font-size:0.7rem">Serviço</span>
                            <strong><?= $totalServicos ?></strong>
                        </span>
                    </div>
                </div>
                <?php endif; ?>
            </div><!-- /table-desktop -->

            <!-- ══════════ CARDS (mobile ≤ 768px) ══════════ -->
            <div class="products-cards">

                <?php if (empty($products)): ?>
                    <div class="product-card" style="text-align:center;padding:40px 16px">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="1.5"
                             style="width:40px;height:40px;color:var(--gray-300);margin:0 auto 12px;display:block">
                            <rect x="2" y="7" width="20" height="14" rx="2"/>
                            <path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>
                        </svg>
                        <p style="color:var(--gray-400);margin:0">Nenhum item encontrado</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($products as $p): ?>
                    <div class="product-card">

                        <!-- Descrição + Preço -->
                        <div class="product-card-header">
                            <div class="product-card-desc"><?= sanitize($p['description']) ?></div>
                            <div class="product-card-price"><?= formatMoney((float)$p['price']) ?></div>
                        </div>

                        <!-- Badge tipo + data -->
                        <div class="product-card-meta">
                            <span class="badge <?= $p['type'] === 'produto' ? 'status-sent' : 'status-approved' ?>">
                                <?= $p['type'] === 'produto' ? 'Produto' : 'Serviço' ?>
                            </span>
                            <span class="product-card-date">
                                Cadastrado em <?= formatDate($p['created_at']) ?>
                            </span>
                        </div>

                        <!-- Botões de ação -->
                        <div class="product-card-actions">
                            <button onclick="fillProductForm(<?= htmlspecialchars(json_encode($p)) ?>)"
                                    class="btn btn-secondary btn-sm"
                                    data-modal-open="modal-product">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/>
                                    <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/>
                                </svg>
                                Editar
                            </button>
                            <button onclick="confirmDelete('products.php?delete=<?= $p['id'] ?>', 'Deseja excluir este item?')"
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

            </div><!-- /products-cards -->

            <!-- Rodapé mobile -->
            <?php if (!empty($products)): ?>
            <div class="mobile-footer">
                <div class="mobile-footer-inner">
                    <span style="display:flex;align-items:center;gap:6px;color:var(--gray-500)">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="7" width="20" height="14" rx="2"/>
                            <path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>
                        </svg>
                        <?= count($products) ?> item(ns) encontrado(s)
                    </span>
                    <div style="display:flex;gap:10px;align-items:center">
                        <span style="display:flex;align-items:center;gap:4px">
                            <span class="badge status-sent" style="font-size:0.68rem">Produto</span>
                            <strong><?= $totalProdutos ?></strong>
                        </span>
                        <span style="display:flex;align-items:center;gap:4px">
                            <span class="badge status-approved" style="font-size:0.68rem">Serviço</span>
                            <strong><?= $totalServicos ?></strong>
                        </span>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /page-content -->
    </div><!-- /main-content -->
</div><!-- /app-layout -->

<!-- ══════════════ Modal Novo / Editar Item ══════════════ -->
<div class="modal-overlay" id="modal-product">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title" id="modal-product-title">Novo Item</span>
            <button class="modal-close" data-modal-close>✕</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="product-id" value="0">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tipo *</label>
                        <select name="type" id="product-type" class="form-control">
                            <option value="produto">Produto</option>
                            <option value="servico">Serviço</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Valor *</label>
                        <input type="text" name="price" id="product-price" class="form-control"
                               data-mask="money" placeholder="R$ 0,00">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Descrição *</label>
                    <input type="text" name="description" id="product-description" class="form-control"
                           placeholder="Descreva o produto ou serviço" required>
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
                    Salvar Item
                </button>
            </div>
        </form>
    </div>
</div>

<script src="script.js"></script>
<script>
function resetProductForm() {
    document.getElementById('modal-product-title').textContent = 'Novo Item';
    document.getElementById('product-id').value          = '0';
    document.getElementById('product-type').value        = 'produto';
    document.getElementById('product-description').value = '';
    setMoneyValue(document.getElementById('product-price'), 0);
}

function fillProductForm(p) {
    document.getElementById('modal-product-title').textContent = 'Editar Item';
    document.getElementById('product-id').value          = p.id;
    document.getElementById('product-type').value        = p.type;
    document.getElementById('product-description').value = p.description;
    setMoneyValue(document.getElementById('product-price'), p.price);
}
</script>
</body>
</html>