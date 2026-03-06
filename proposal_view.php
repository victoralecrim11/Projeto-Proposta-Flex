<?php
// ==============================================
// PROPOSTA FLEX - Visualização Pública da Proposta
// ==============================================

require_once 'db.php';
require_once 'auth.php';

$token = trim($_GET['token'] ?? '');

if (!$token) {
    http_response_code(404);
    die('Proposta não encontrada.');
}

$db = getDB();

// Load proposal
$stmt = $db->prepare("
    SELECT p.*, c.name AS client_name, c.phone AS client_phone, c.email AS client_email,
           u.company_name, u.name AS user_name, u.whatsapp AS user_whatsapp, u.email AS user_email
    FROM proposals p
    JOIN clients c ON c.id = p.client_id
    JOIN users u ON u.id = p.user_id
    WHERE p.public_token = ?
");
$stmt->execute([$token]);
$proposal = $stmt->fetch();

if (!$proposal) {
    http_response_code(404);
    die('Proposta não encontrada ou link inválido.');
}

// Handle approval/rejection
$message = '';
$messageType = '';

if (isset($_GET['action'])) {
    $action = $_GET['action'];
    if ($action === 'approve' && $proposal['status'] !== 'aprovado') {
        $db->prepare("UPDATE proposals SET status='aprovado', updated_at=NOW() WHERE public_token=?")->execute([$token]);
        $proposal['status'] = 'aprovado';
        $message = '✅ Proposta aprovada com sucesso!';
        $messageType = 'success';
    } elseif ($action === 'reject' && $proposal['status'] !== 'reprovado') {
        $db->prepare("UPDATE proposals SET status='reprovado', updated_at=NOW() WHERE public_token=?")->execute([$token]);
        $proposal['status'] = 'reprovado';
        $message = '❌ Proposta reprovada.';
        $messageType = 'error';
    }
}

// Load items
$stmt2 = $db->prepare("SELECT * FROM proposal_items WHERE proposal_id = ? ORDER BY sort_order, id");
$stmt2->execute([$proposal['id']]);
$items = $stmt2->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proposta #<?= str_pad($proposal['number'], 4, '0', STR_PAD_LEFT) ?> — <?= htmlspecialchars($proposal['company_name']) ?></title>
    <link rel="stylesheet" href="style.css">
    <style>
    body { background: #f1f5f9; }
    .public-header {
        background: linear-gradient(135deg, #1e40af 0%, #2563eb 50%, #0ea5e9 100%);
        padding: 28px 0 80px;
    }
    .public-container { max-width: 800px; margin: 0 auto; padding: 0 20px; }
    .proposal-card {
        background: #fff;
        border-radius: 16px;
        box-shadow: 0 20px 60px rgba(0,0,0,0.1);
        margin-top: -60px;
        overflow: hidden;
    }
    .proposal-meta {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 20px;
        padding: 24px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }
    .meta-item label { font-size: 0.72rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; }
    .meta-item span  { display: block; font-size: 0.92rem; font-weight: 500; color: #1e293b; margin-top: 3px; }
    .action-bar {
        display: flex; gap: 12px; justify-content: center; flex-wrap: wrap;
        padding: 24px;
        background: #fff;
        border-top: 1px solid #e2e8f0;
    }
    .btn-approve { background: #10b981; color: #fff; border: none; padding: 12px 32px; border-radius: 10px; font-family: 'Poppins', sans-serif; font-size: 0.95rem; font-weight: 600; cursor: pointer; transition: all 0.15s; }
    .btn-approve:hover { background: #059669; transform: translateY(-1px); }
    .btn-reject  { background: #fff; color: #ef4444; border: 2px solid #ef4444; padding: 12px 32px; border-radius: 10px; font-family: 'Poppins', sans-serif; font-size: 0.95rem; font-weight: 600; cursor: pointer; transition: all 0.15s; }
    .btn-reject:hover  { background: #fef2f2; }
    </style>
</head>
<body>
<div class="public-header">
    <div class="public-container">
        <div style="color:rgba(255,255,255,0.8);font-size:0.82rem;margin-bottom:6px">Proposta Comercial</div>
        <h1 style="color:#fff;font-size:1.6rem;font-weight:700;margin-bottom:4px">
            <?= htmlspecialchars($proposal['title']) ?>
        </h1>
        <div style="color:rgba(255,255,255,0.7);font-size:0.9rem">
            <?= htmlspecialchars($proposal['company_name']) ?> &bull;
            Proposta #<?= str_pad($proposal['number'], 4, '0', STR_PAD_LEFT) ?>
        </div>
    </div>
</div>

<div class="public-container" style="padding-bottom:48px">
    <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?>" style="margin:20px 0 0">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="proposal-card" style="margin-top:<?= $message ? '16px' : '-60px' ?>">
        <!-- Meta info -->
        <div class="proposal-meta">
            <div class="meta-item">
                <label>Cliente</label>
                <span><?= htmlspecialchars($proposal['client_name']) ?></span>
            </div>
            <div class="meta-item">
                <label>Data da Proposta</label>
                <span><?= formatDate($proposal['proposal_date']) ?></span>
            </div>
            <div class="meta-item">
                <label>Emitido por</label>
                <span><?= htmlspecialchars($proposal['company_name']) ?></span>
            </div>
            <div class="meta-item">
                <label>Status</label>
                <span>
                    <span class="badge <?= getStatusClass($proposal['status']) ?>" style="font-size:0.82rem">
                        <?= getStatusLabel($proposal['status']) ?>
                    </span>
                </span>
            </div>
        </div>

        <!-- Items -->
        <div style="padding:24px">
            <h3 style="font-size:0.9rem;font-weight:600;color:var(--gray-700);margin-bottom:16px;text-transform:uppercase;letter-spacing:0.5px">Itens da Proposta</h3>
            <?php if (empty($items)): ?>
                <p class="text-muted">Nenhum item nesta proposta.</p>
            <?php else: ?>
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse">
                        <thead>
                            <tr style="background:#f8fafc">
                                <th style="padding:10px 14px;text-align:left;font-size:0.75rem;font-weight:600;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0">Descrição</th>
                                <th style="padding:10px 14px;text-align:center;font-size:0.75rem;font-weight:600;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0">Qtde</th>
                                <th style="padding:10px 14px;text-align:right;font-size:0.75rem;font-weight:600;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0">Vlr Unit.</th>
                                <th style="padding:10px 14px;text-align:right;font-size:0.75rem;font-weight:600;color:#64748b;text-transform:uppercase;border-bottom:1px solid #e2e8f0">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $item): ?>
                            <tr>
                                <td style="padding:12px 14px;font-size:0.88rem;color:#334155;border-bottom:1px solid #f1f5f9"><?= htmlspecialchars($item['description']) ?></td>
                                <td style="padding:12px 14px;font-size:0.88rem;color:#334155;text-align:center;border-bottom:1px solid #f1f5f9"><?= number_format((float)$item['quantity'], 0, ',', '.') ?>x</td>
                                <td style="padding:12px 14px;font-size:0.88rem;color:#334155;text-align:right;border-bottom:1px solid #f1f5f9"><?= formatMoney((float)$item['unit_price']) ?></td>
                                <td style="padding:12px 14px;font-size:0.88rem;font-weight:600;color:#1e293b;text-align:right;border-bottom:1px solid #f1f5f9"><?= formatMoney((float)$item['total_price']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:#f0f7ff">
                                <td colspan="3" style="padding:14px 16px;text-align:right;font-weight:700;font-size:0.92rem;color:#1e40af">VALOR TOTAL</td>
                                <td style="padding:14px 16px;text-align:right;font-weight:700;font-size:1.1rem;color:#1e40af"><?= formatMoney((float)$proposal['total_value']) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>

            <?php if ($proposal['observations']): ?>
                <div style="margin-top:20px;padding:16px;background:#f8fafc;border-radius:10px;border-left:3px solid #2563eb">
                    <div style="font-size:0.78rem;font-weight:600;text-transform:uppercase;color:#64748b;margin-bottom:6px">Observações</div>
                    <div style="font-size:0.875rem;color:#334155;line-height:1.6"><?= nl2br(htmlspecialchars($proposal['observations'])) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Action bar -->
        <?php if (!in_array($proposal['status'], ['aprovado', 'reprovado'])): ?>
        <div class="action-bar">
            <p style="width:100%;text-align:center;font-size:0.875rem;color:#64748b;margin-bottom:4px">
                Você deseja aprovar ou reprovar esta proposta?
            </p>
            <a href="?token=<?= urlencode($token) ?>&action=approve" class="btn-approve">✅ Aprovar Proposta</a>
            <a href="?token=<?= urlencode($token) ?>&action=reject"  class="btn-reject">❌ Reprovar</a>
        </div>
        <?php else: ?>
        <div class="action-bar">
            <div class="badge <?= getStatusClass($proposal['status']) ?>" style="font-size:0.9rem;padding:10px 20px">
                <?php if ($proposal['status'] === 'aprovado'): ?>
                    ✅ Esta proposta foi aprovada
                <?php else: ?>
                    ❌ Esta proposta foi reprovada
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Footer -->
        <div style="padding:16px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;text-align:center">
            <p style="font-size:0.78rem;color:#94a3b8">
                Proposta gerada por <strong><?= htmlspecialchars($proposal['company_name']) ?></strong>
                <?php if ($proposal['user_whatsapp']): ?>
                    &bull; WhatsApp: <?= formatPhone($proposal['user_whatsapp']) ?>
                <?php endif; ?>
            </p>
            <p style="font-size:0.72rem;color:#cbd5e1;margin-top:4px">Proposta Flex &bull; Sistema de Gestão de Propostas</p>
        </div>
    </div>
</div>
</body>
</html>
