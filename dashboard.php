<?php
// ==============================================
// PROPOSTA FLEX - Dashboard
// ==============================================

require_once 'auth.php';
require_once 'db.php';
requireLogin();

$db     = getDB();
$userId = currentUserId();

// ── Estatísticas ────────────────────────────────────────────────────────────
$stats = $db->prepare("
    SELECT
        (SELECT COUNT(*) FROM clients   WHERE user_id = ?) AS total_clients,
        (SELECT COUNT(*) FROM proposals WHERE user_id = ?) AS total_proposals,
        (SELECT COUNT(*) FROM proposals WHERE user_id = ? AND status = 'aprovado') AS approved,
        (SELECT COALESCE(SUM(total_value),0) FROM proposals WHERE user_id = ? AND status = 'aprovado') AS approved_value,
        (SELECT COUNT(*) FROM proposals WHERE user_id = ? AND status IN ('rascunho','enviado')) AS pending
");
$stats->execute([$userId, $userId, $userId, $userId, $userId]);
$s = $stats->fetch();

// ── Gráfico: últimos 6 meses ────────────────────────────────────────────────
$chart = $db->prepare("
    SELECT DATE_FORMAT(proposal_date, '%Y-%m') AS month,
           COALESCE(SUM(total_value), 0) AS total
    FROM proposals
    WHERE user_id = ? AND status = 'aprovado'
      AND proposal_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY month
    ORDER BY month ASC
");
$chart->execute([$userId]);
$chartData = $chart->fetchAll();

$months   = [];
for ($i = 5; $i >= 0; $i--) {
    $months[] = date('Y-m', strtotime("-$i months"));
}
$chartLabels = [];
$chartValues = [];
$chartMap    = array_column($chartData, 'total', 'month');
foreach ($months as $m) {
    $chartLabels[] = date('M/y', strtotime($m . '-01'));
    $chartValues[] = (float)($chartMap[$m] ?? 0);
}

// ── Follow-up hoje ──────────────────────────────────────────────────────────
$followups = $db->prepare("
    SELECT p.*, c.name AS client_name, c.phone AS client_phone
    FROM proposals p
    JOIN clients c ON c.id = p.client_id
    WHERE p.user_id = ? AND p.followup_date = CURDATE()
    ORDER BY p.number DESC
");
$followups->execute([$userId]);
$followupList = $followups->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        /* ── Stats grid ─────────────────────────────────────── */
        /* Desktop: 5 colunas / Tablet: 2-3 / Mobile: 1 coluna */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 14px;
            margin-bottom: 20px;
        }
        @media (max-width: 1100px) {
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; gap: 10px; }
        }

        /* Stat card mobile: ícone à direita, sem quebrar */
        .stat-card {
            background: #fff;
            border-radius: var(--radius-lg);
            border: 1px solid var(--gray-200);
            padding: 18px 20px;
        }
        .stat-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .stat-label {
            font-size: 0.78rem;
            color: var(--gray-500);
            font-weight: 500;
            margin-bottom: 4px;
        }
        .stat-value {
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--gray-900);
            line-height: 1;
        }
        @media (max-width: 768px) {
            .stat-value { font-size: 1.4rem; }
        }

        /* ── Grid gráfico + follow-up ───────────────────────── */
        .dashboard-bottom {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 24px;
        }
        @media (max-width: 900px) {
            .dashboard-bottom { grid-template-columns: 1fr; }
        }

        /* ── Follow-up cards mobile ─────────────────────────── */
        .followup-table-wrap {
            max-height: 280px;
            overflow-y: auto;
        }
        @media (max-width: 768px) {
            .followup-table-wrap { max-height: none; overflow-y: visible; }
        }

        /* Follow-up: linha compacta */
        .followup-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--gray-100);
        }
        .followup-row:last-child { border-bottom: none; }
        .followup-info { flex: 1; min-width: 0; }
        .followup-num {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--gray-800);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .followup-client {
            font-size: 0.75rem;
            color: var(--gray-500);
            margin-top: 1px;
        }
        .followup-value {
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--gray-700);
            white-space: nowrap;
        }
        .followup-actions { flex-shrink: 0; }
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
                <span class="topbar-title">Dashboard</span>
            </div>
            <a href="proposal_edit.php" class="btn btn-primary btn-sm">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.5" width="14" height="14">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5"  y1="12" x2="19" y2="12"/>
                </svg>
                Nova Proposta
            </a>
        </div>

        <div class="page-content">

            <?php if ($flash): ?>
                <div class="alert alert-<?= $flash['type'] ?>" data-auto-dismiss>
                    <?= sanitize($flash['message']) ?>
                </div>
            <?php endif; ?>

            <!-- ── Stats ───────────────────────────────────────── -->
            <div class="stats-grid">

                <!-- Total de Clientes -->
                <div class="stat-card">
                    <div class="stat-card-top">
                        <div>
                            <div class="stat-label">Total de Clientes</div>
                            <div class="stat-value"><?= (int)$s['total_clients'] ?></div>
                        </div>
                        <div class="stat-icon blue">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2">
                                <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M23 21v-2a4 4 0 00-3-3.87"/>
                                <path d="M16 3.13a4 4 0 010 7.75"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Total de Propostas -->
                <div class="stat-card">
                    <div class="stat-card-top">
                        <div>
                            <div class="stat-label">Total de Propostas</div>
                            <div class="stat-value"><?= (int)$s['total_proposals'] ?></div>
                        </div>
                        <div class="stat-icon indigo">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Aprovadas -->
                <div class="stat-card">
                    <div class="stat-card-top">
                        <div>
                            <div class="stat-label">Aprovadas</div>
                            <div class="stat-value"><?= (int)$s['approved'] ?></div>
                        </div>
                        <div class="stat-icon green">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Valor Aprovado -->
                <div class="stat-card">
                    <div class="stat-card-top">
                        <div>
                            <div class="stat-label">Valor Aprovado</div>
                            <div class="stat-value" style="font-size:1.1rem">
                                <?= formatMoney((float)$s['approved_value']) ?>
                            </div>
                        </div>
                        <div class="stat-icon green">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2">
                                <line x1="12" y1="1" x2="12" y2="23"/>
                                <path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Pendentes -->
                <div class="stat-card">
                    <div class="stat-card-top">
                        <div>
                            <div class="stat-label">Pendentes</div>
                            <div class="stat-value"><?= (int)$s['pending'] ?></div>
                        </div>
                        <div class="stat-icon orange">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                 stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/>
                            </svg>
                        </div>
                    </div>
                </div>

            </div><!-- /stats-grid -->

            <!-- ── Gráfico + Follow-up ─────────────────────────── -->
            <div class="dashboard-bottom">

                <!-- Gráfico -->
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">Aprovadas — Últimos 6 Meses</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-container">
                            <canvas id="chartApproved"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Follow-up hoje -->
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">Follow-up Hoje</span>
                        <span class="badge status-sent"><?= count($followupList) ?> proposta(s)</span>
                    </div>
                    <div class="followup-table-wrap">
                        <?php if (empty($followupList)): ?>
                            <div class="empty-state">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                                     fill="none" stroke="currentColor" stroke-width="1.5">
                                    <circle cx="12" cy="12" r="10"/>
                                    <polyline points="12 6 12 12 16 14"/>
                                </svg>
                                <p>Nenhum follow-up para hoje</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($followupList as $f): ?>
                            <div class="followup-row">
                                <div class="followup-info">
                                    <div class="followup-num">
                                        #<?= str_pad($f['number'], 4, '0', STR_PAD_LEFT) ?>
                                        — <?= sanitize($f['title']) ?>
                                    </div>
                                    <div class="followup-client"><?= sanitize($f['client_name']) ?></div>
                                </div>
                                <div class="followup-value"><?= formatMoney((float)$f['total_value']) ?></div>
                                <div class="followup-actions">
                                    <?php if ($f['client_phone']): ?>
                                        <?php $wa = getWhatsAppNumber($f['client_phone']); ?>
                                        <a href="https://wa.me/<?= $wa ?>" target="_blank"
                                           class="btn btn-success btn-sm btn-icon"
                                           title="WhatsApp: <?= formatPhone($f['client_phone']) ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                                 viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/>
                                                <path d="M12 0C5.373 0 0 5.373 0 12c0 2.024.502 3.93 1.382 5.601L0 24l6.545-1.358A11.945 11.945 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.818 9.818 0 01-4.957-1.348l-.356-.211-3.68.764.777-3.585-.231-.369A9.818 9.818 0 1112 21.818z"/>
                                            </svg>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div><!-- /dashboard-bottom -->

        </div><!-- /page-content -->
    </div><!-- /main-content -->
</div><!-- /app-layout -->

<script src="script.js"></script>
<script>
const ctx = document.getElementById('chartApproved');
if (ctx) {
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Valor Aprovado (R$)',
                data: <?= json_encode($chartValues) ?>,
                backgroundColor: 'rgba(37,99,235,0.15)',
                borderColor: '#2563EB',
                borderWidth: 2,
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: c => 'R$ ' + c.raw.toFixed(2)
                            .replace('.', ',')
                            .replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.')
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: v => 'R$ ' + v.toFixed(0)
                            .replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.')
                    }
                }
            }
        }
    });
}
</script>
</body>
</html>