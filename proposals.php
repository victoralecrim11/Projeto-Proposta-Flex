<?php
// ==============================================
// PROPOSTA FLEX - Lista de Propostas
// ==============================================

require_once 'auth.php';
require_once 'db.php';
requireLogin();

$db = getDB();
$userId = currentUserId();

// Quick status update
if (isset($_GET['set_status']) && isset($_GET['id'])) {
  $id = (int) $_GET['id'];
  $status = $_GET['set_status'];
  $valid = ['rascunho', 'enviado', 'aprovado', 'reprovado'];
  if (in_array($status, $valid)) {
    $stmt = $db->prepare("UPDATE proposals SET status=?, updated_at=NOW() WHERE id=? AND user_id=?");
    $stmt->execute([$status, $id, $userId]);
    setFlash('success', 'Status atualizado.');
  }
  header('Location: proposals.php');
  exit;
}

// Delete
if (isset($_GET['delete'])) {
  $id = (int) $_GET['delete'];
  $db->prepare("DELETE FROM proposals WHERE id = ? AND user_id = ?")->execute([$id, $userId]);
  setFlash('success', 'Proposta excluída.');
  header('Location: proposals.php');
  exit;
}

// Filters
$filterClient = (int) ($_GET['client_id'] ?? 0);
$filterStatus = $_GET['status'] ?? '';
$filterFollowup = $_GET['followup'] ?? '';

$query = "SELECT p.*, c.name AS client_name, c.phone AS client_phone
           FROM proposals p
           JOIN clients c ON c.id = p.client_id
           WHERE p.user_id = ?";
$params = [$userId];
if ($filterClient) {
  $query .= " AND p.client_id = ?";
  $params[] = $filterClient;
}
if ($filterStatus) {
  $query .= " AND p.status = ?";
  $params[] = $filterStatus;
}
if ($filterFollowup) {
  $fDate = date('Y-m-d', strtotime(str_replace('/', '-', $filterFollowup)));
  $query .= " AND p.followup_date = ?";
  $params[] = $fDate;
}
$query .= " ORDER BY p.number DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$proposals = $stmt->fetchAll();

// Clients for filter dropdown
$clientsQ = $db->prepare("SELECT id, name FROM clients WHERE user_id = ? ORDER BY name");
$clientsQ->execute([$userId]);
$clientsList = $clientsQ->fetchAll();

$user = currentUser();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Propostas - Proposta Flex</title>
  <link rel="stylesheet" href="style.css">
  <style>
    /* ═══════════════════════════════════════════════
           FILTROS
        ═══════════════════════════════════════════════ */
    .filters-form {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: flex-end;
      margin-bottom: 18px;
    }

    .filter-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }

    .filter-wrap>svg {
      position: absolute;
      left: 10px;
      pointer-events: none;
      color: var(--gray-400);
      z-index: 1;
    }

    .filter-wrap .form-control {
      padding-left: 32px;
    }

    /* ═══════════════════════════════════════════════
           STATUS SELECT NATIVO — cores por status
        ═══════════════════════════════════════════════ */
    .status-select {
      appearance: auto;
      -webkit-appearance: auto;
      padding: 5px 10px 5px 10px;
      border-width: 1.5px;
      border-style: solid;
      border-radius: 6px;
      font-family: 'Poppins', sans-serif;
      font-size: 0.82rem;
      font-weight: 600;
      cursor: pointer;
      outline: none;
      width: 100%;
      transition: border-color 0.15s, background 0.15s, color 0.15s;
    }

    .status-select:focus {
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    /* Rascunho — cinza */
    .status-select.s-rascunho {
      background: #F3F4F6;
      border-color: #D1D5DB;
      color: #6B7280;
    }
    .status-select.s-rascunho:focus { box-shadow: 0 0 0 3px rgba(107,114,128,0.15); }

    /* Enviado — azul */
    .status-select.s-enviado {
      background: #EFF6FF;
      border-color: #93C5FD;
      color: #1D4ED8;
    }
    .status-select.s-enviado:focus { box-shadow: 0 0 0 3px rgba(59,130,246,0.15); }

    /* Aprovado — verde */
    .status-select.s-aprovado {
      background: #ECFDF5;
      border-color: #6EE7B7;
      color: #065F46;
    }
    .status-select.s-aprovado:focus { box-shadow: 0 0 0 3px rgba(16,185,129,0.15); }

    /* Reprovado — vermelho */
    .status-select.s-reprovado {
      background: #FEF2F2;
      border-color: #FCA5A5;
      color: #991B1B;
    }
    .status-select.s-reprovado:focus { box-shadow: 0 0 0 3px rgba(239,68,68,0.15); }

    /* ═══════════════════════════════════════════════
           BOTÕES ÍCONE QUADRADO
        ═══════════════════════════════════════════════ */
    .btn-icon-sq {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 34px;
      height: 34px;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      transition: filter 0.15s, transform 0.1s;
      text-decoration: none;
      flex-shrink: 0;
    }

    .btn-icon-sq:hover {
      filter: brightness(0.87);
      transform: translateY(-1px);
    }

    .btn-icon-sq:active {
      transform: translateY(0);
    }

    .btn-icon-sq svg {
      width: 15px;
      height: 15px;
    }

    .btn-icon-sq.green {
      background: #10B981;
      color: #fff;
    }

    .btn-icon-sq.gray {
      background: #E5E7EB;
      color: #4B5563;
    }

    .btn-icon-sq.red {
      background: #EF4444;
      color: #fff;
    }

    /* ═══════════════════════════════════════════════
           FOLLOW-UP DESTAQUES
        ═══════════════════════════════════════════════ */
    .fu-today {
      color: #059669;
      font-weight: 600;
      font-size: 0.82rem;
    }

    .fu-past {
      color: #EF4444;
      font-size: 0.82rem;
    }

    .fu-normal {
      font-size: 0.82rem;
    }

    /* ═══════════════════════════════════════════════
           RODAPÉ TABELA
        ═══════════════════════════════════════════════ */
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

    /* ═══════════════════════════════════════════════
           CARDS MOBILE — visíveis só em telas pequenas
        ═══════════════════════════════════════════════ */
    .proposal-cards {
      display: none;
      flex-direction: column;
      gap: 12px;
    }

    .proposal-card {
      background: #fff;
      border: 1px solid var(--gray-200);
      border-radius: 12px;
      padding: 16px;
      box-shadow: var(--shadow-sm);
    }

    .pc-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 12px;
    }

    .pc-number {
      font-size: 0.95rem;
      font-weight: 700;
      color: var(--gray-900);
    }

    .pc-title {
      font-size: 0.78rem;
      color: var(--gray-500);
      margin-top: 2px;
    }

    .pc-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 10px 16px;
      margin-bottom: 14px;
    }

    .pc-field-label {
      font-size: 0.67rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: var(--gray-400);
      margin-bottom: 2px;
    }

    .pc-field-value {
      font-size: 0.85rem;
      color: var(--gray-800);
      font-weight: 500;
    }

    .pc-actions {
      display: flex;
      gap: 8px;
      padding-top: 12px;
      border-top: 1px solid var(--gray-100);
      flex-wrap: wrap;
    }

    .pc-status-wrap {
      grid-column: 1 / -1;
    }

    /* ═══════════════════════════════════════════════
           RESPONSIVO
        ═══════════════════════════════════════════════ */

    /* Tablet: oculta colunas menos importantes */
    @media (max-width: 1024px) {
      .col-followup {
        display: none;
      }
    }

    /* Mobile: troca tabela por cards */
    @media (max-width: 768px) {
      .proposals-table-wrap { display: none; }
      .proposal-cards       { display: flex; }

      .filters-form { flex-direction: column; gap: 8px; }
      .filter-wrap,
      .filter-wrap .form-control,
      .filters-form .btn { width: 100%; max-width: 100%; }
      .filters-form .btn  { justify-content: center; }

      .topbar-title  { font-size: 0.9rem; }
      .page-content  { padding: 14px; }
    }

    /* Mobile portrait */
    @media (max-width: 480px) {
      .pc-grid            { grid-template-columns: 1fr; }
      .pc-status-wrap     { grid-column: 1; }
      .btn-icon-sq        { width: 38px; height: 38px; }
      .btn-icon-sq svg    { width: 17px; height: 17px; }
    }
  </style>
</head>

<body>
  <div class="app-layout">
    <?php include 'menu.php'; ?>

    <div class="main-content">

      <!-- ── Topbar ──────────────────────────────────── -->
      <div class="topbar">
        <div class="d-flex align-center gap-2">
          <button class="hamburger" id="hamburger">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="3" y1="6" x2="21" y2="6" />
              <line x1="3" y1="12" x2="21" y2="12" />
              <line x1="3" y1="18" x2="21" y2="18" />
            </svg>
          </button>
          <span class="topbar-title">Propostas</span>
        </div>
        <a href="proposal_edit.php" class="btn btn-primary btn-sm">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
            stroke-width="2.5" width="14" height="14">
            <line x1="12" y1="5" x2="12" y2="19" />
            <line x1="5" y1="12" x2="19" y2="12" />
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

        <!-- ── Filtros ─────────────────────────────── -->
        <form method="GET" class="filters-form">

          <!-- Cliente -->
          <div class="filter-wrap">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
              stroke="currentColor" stroke-width="2">
              <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" />
              <circle cx="9" cy="7" r="4" />
            </svg>
            <select name="client_id" class="form-control" style="min-width:160px">
              <option value="">Todos os clientes</option>
              <?php foreach ($clientsList as $cl): ?>
                <option value="<?= $cl['id'] ?>" <?= $filterClient == $cl['id'] ? 'selected' : '' ?>>
                  <?= sanitize($cl['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Status -->
          <div class="filter-wrap">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
              stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10" />
              <polyline points="12 6 12 12 16 14" />
            </svg>
            <select name="status" class="form-control" style="min-width:148px">
              <option value="">Todos os status</option>
              <option value="rascunho" <?= $filterStatus === 'rascunho' ? 'selected' : '' ?>>Rascunho</option>
              <option value="enviado"  <?= $filterStatus === 'enviado'  ? 'selected' : '' ?>>Enviado</option>
              <option value="aprovado" <?= $filterStatus === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
              <option value="reprovado"<?= $filterStatus === 'reprovado'? 'selected' : '' ?>>Reprovado</option>
            </select>
          </div>

          <!-- Follow-up -->
          <div class="filter-wrap">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none"
              stroke="currentColor" stroke-width="2">
              <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
              <line x1="16" y1="2" x2="16" y2="6" />
              <line x1="8"  y1="2" x2="8"  y2="6" />
              <line x1="3"  y1="10" x2="21" y2="10" />
            </svg>
            <input type="text" name="followup" class="form-control" placeholder="Follow-up: dd/mm/aaaa"
              data-mask="date"
              value="<?= sanitize($filterFollowup) ?>" style="max-width:196px">
          </div>

          <!-- Filtrar -->
          <button type="submit" class="btn btn-primary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
              stroke-width="2" width="14" height="14">
              <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3" />
            </svg>
            Filtrar
          </button>

          <!-- Limpar -->
          <a href="proposals.php" class="btn btn-secondary btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
              stroke-width="2" width="14" height="14">
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6"  y1="6" x2="18" y2="18" />
            </svg>
            Limpar
          </a>
        </form>

        <!-- ════════════════════════════════════════════
                 DESKTOP: TABELA
            ════════════════════════════════════════════ -->
        <div class="card proposals-table-wrap">
          <div class="table-wrapper">
            <table>
              <thead>
                <tr>
                  <th>Proposta</th>
                  <th>Cliente</th>
                  <th>Valor Total</th>
                  <th>Status</th>
                  <th>Data</th>
                  <th class="col-followup">Follow-up</th>
                  <th style="text-align:center">Ações</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($proposals)): ?>
                  <tr>
                    <td colspan="7">
                      <div class="empty-state">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                          stroke-width="1.5">
                          <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                          <polyline points="14 2 14 8 20 8" />
                        </svg>
                        <p>Nenhuma proposta encontrada</p>
                      </div>
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($proposals as $p):
                    $today = date('Y-m-d');
                    $isToday = ($p['followup_date'] ?? '') === $today;
                    $isPast  = ($p['followup_date'] ?? '') < $today && !empty($p['followup_date']);
                    $fuCls   = $isToday ? 'fu-today' : ($isPast ? 'fu-past' : 'fu-normal');

                    $template = $user['whatsapp_template'] ?? 'Olá #CLIENTE#! Segue o link da proposta #PROPOSTA# no valor de #VALOR#: #LINK#';
                    $link     = APP_URL . '/proposal_view.php?token=' . $p['public_token'];
                    $msg      = str_replace(
                      ['#CLIENTE#', '#PROPOSTA#', '#VALOR#', '#LINK#'],
                      [$p['client_name'], '#' . str_pad($p['number'], 4, '0', STR_PAD_LEFT), formatMoney((float) $p['total_value']), $link],
                      $template
                    );
                    $waNumber = $p['client_phone'] ? getWhatsAppNumber($p['client_phone']) : '';
                    $waUrl    = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($msg);
                    ?>
                    <tr>
                      <!-- Proposta -->
                      <td>
                        <strong style="color:var(--gray-900)">
                          #<?= str_pad($p['number'], 4, '0', STR_PAD_LEFT) ?>
                        </strong>
                        <?php if (!empty($p['title'])): ?>
                          <div style="font-size:0.75rem;color:var(--gray-500);margin-top:1px;
                                      max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                            <?= sanitize($p['title']) ?>
                          </div>
                        <?php endif; ?>
                      </td>

                      <!-- Cliente -->
                      <td><?= sanitize($p['client_name']) ?></td>

                      <!-- Valor -->
                      <td><strong><?= formatMoney((float) $p['total_value']) ?></strong></td>

                      <!-- Status -->
                      <td>
                        <select class="status-select s-<?= $p['status'] ?>"
                                data-id="<?= $p['id'] ?>"
                                onchange="applyStatus(this)">
                          <option value="rascunho" <?= $p['status'] === 'rascunho' ? 'selected' : '' ?>>Rascunho</option>
                          <option value="enviado"  <?= $p['status'] === 'enviado'  ? 'selected' : '' ?>>Enviado</option>
                          <option value="aprovado" <?= $p['status'] === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
                          <option value="reprovado"<?= $p['status'] === 'reprovado'? 'selected' : '' ?>>Reprovado</option>
                        </select>
                      </td>

                      <!-- Data -->
                      <td style="font-size:0.85rem"><?= formatDate($p['proposal_date']) ?></td>

                      <!-- Follow-up -->
                      <td class="col-followup">
                        <?php if ($p['followup_date']): ?>
                          <span class="<?= $fuCls ?>">
                            <?= $isToday ? '📅 ' : '' ?><?= formatDate($p['followup_date']) ?>
                          </span>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                      </td>

                      <!-- Ações -->
                      <td>
                        <div class="table-actions" style="justify-content:center;gap:6px">
                          <a href="<?= $waUrl ?>" target="_blank" class="btn-icon-sq green" title="WhatsApp">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                              <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
                              <path d="M12 0C5.373 0 0 5.373 0 12c0 2.024.502 3.93 1.382 5.601L0 24l6.545-1.358A11.945 11.945 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.818 9.818 0 01-4.957-1.348l-.356-.211-3.68.764.777-3.585-.231-.369A9.818 9.818 0 1112 21.818z" />
                            </svg>
                          </a>
                          <a href="proposal_edit.php?id=<?= $p['id'] ?>" class="btn-icon-sq gray" title="Editar">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                              <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7" />
                              <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z" />
                            </svg>
                          </a>
                          <a href="proposal_view.php?token=<?= $p['public_token'] ?>" target="_blank"
                            class="btn-icon-sq gray" title="Ver">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                              <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                              <circle cx="12" cy="12" r="3" />
                            </svg>
                          </a>
                          <button
                            onclick="confirmDelete('proposals.php?delete=<?= $p['id'] ?>','Excluir a proposta #<?= str_pad($p['number'], 4, '0', STR_PAD_LEFT) ?>?')"
                            class="btn-icon-sq red" title="Excluir">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                              <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
                            </svg>
                          </button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>

          <!-- Rodapé -->
          <?php if (!empty($proposals)):
            $totalValue    = array_sum(array_column($proposals, 'total_value'));
            $totalApproved = array_sum(array_column(
              array_filter($proposals, fn($p) => $p['status'] === 'aprovado'),
              'total_value'
            ));
            ?>
            <div class="table-footer">
              <span class="text-muted" style="display:flex;align-items:center;gap:5px">
                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none"
                  stroke="currentColor" stroke-width="2">
                  <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                  <polyline points="14 2 14 8 20 8" />
                </svg>
                <?= count($proposals) ?> proposta(s)
              </span>
              <div style="display:flex;gap:20px;flex-wrap:wrap">
                <span style="color:var(--gray-600)">Total: <strong><?= formatMoney((float) $totalValue) ?></strong></span>
                <span style="color:#059669">Aprovado: <strong><?= formatMoney((float) $totalApproved) ?></strong></span>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <!-- ════════════════════════════════════════════
                 MOBILE: CARDS
            ════════════════════════════════════════════ -->
        <div class="proposal-cards">
          <?php if (empty($proposals)): ?>
            <div class="card">
              <div class="empty-state">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                  stroke-width="1.5">
                  <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
                  <polyline points="14 2 14 8 20 8" />
                </svg>
                <p>Nenhuma proposta encontrada</p>
              </div>
            </div>
          <?php else: ?>
            <?php foreach ($proposals as $p):
              $today    = date('Y-m-d');
              $isToday  = ($p['followup_date'] ?? '') === $today;
              $isPast   = ($p['followup_date'] ?? '') < $today && !empty($p['followup_date']);
              $fuCls    = $isToday ? 'fu-today' : ($isPast ? 'fu-past' : 'fu-normal');

              $template = $user['whatsapp_template'] ?? 'Olá #CLIENTE#! Segue o link da proposta #PROPOSTA# no valor de #VALOR#: #LINK#';
              $link     = APP_URL . '/proposal_view.php?token=' . $p['public_token'];
              $msg      = str_replace(
                ['#CLIENTE#', '#PROPOSTA#', '#VALOR#', '#LINK#'],
                [$p['client_name'], '#' . str_pad($p['number'], 4, '0', STR_PAD_LEFT), formatMoney((float) $p['total_value']), $link],
                $template
              );
              $waNumber = $p['client_phone'] ? getWhatsAppNumber($p['client_phone']) : '';
              $waUrl    = 'https://wa.me/' . $waNumber . '?text=' . rawurlencode($msg);
              ?>
              <div class="proposal-card">

                <!-- Cabeçalho do card -->
                <div class="pc-header">
                  <div>
                    <div class="pc-number">#<?= str_pad($p['number'], 4, '0', STR_PAD_LEFT) ?></div>
                    <?php if (!empty($p['title'])): ?>
                      <div class="pc-title"><?= sanitize($p['title']) ?></div>
                    <?php endif; ?>
                  </div>
                  <strong style="color:var(--primary);font-size:0.95rem;white-space:nowrap">
                    <?= formatMoney((float) $p['total_value']) ?>
                  </strong>
                </div>

                <!-- Grid de campos -->
                <div class="pc-grid">

                  <!-- Cliente -->
                  <div>
                    <div class="pc-field-label">Cliente</div>
                    <div class="pc-field-value"><?= sanitize($p['client_name']) ?></div>
                  </div>

                  <!-- Data -->
                  <div>
                    <div class="pc-field-label">Data</div>
                    <div class="pc-field-value"><?= formatDate($p['proposal_date']) ?></div>
                  </div>

                  <!-- Follow-up -->
                  <div>
                    <div class="pc-field-label">Follow-up</div>
                    <div class="pc-field-value">
                      <?php if ($p['followup_date']): ?>
                        <span class="<?= $fuCls ?>">
                          <?= $isToday ? '📅 ' : '' ?><?= formatDate($p['followup_date']) ?>
                        </span>
                      <?php else: ?>
                        <span class="text-muted">—</span>
                      <?php endif; ?>
                    </div>
                  </div>

                  <!-- Status (ocupa linha inteira no mobile) -->
                  <div class="pc-status-wrap">
                    <div class="pc-field-label">Status</div>
                    <select class="status-select s-<?= $p['status'] ?>"
                            data-id="<?= $p['id'] ?>"
                            onchange="applyStatus(this)"
                            style="max-width:160px">
                      <option value="rascunho" <?= $p['status'] === 'rascunho' ? 'selected' : '' ?>>Rascunho</option>
                      <option value="enviado"  <?= $p['status'] === 'enviado'  ? 'selected' : '' ?>>Enviado</option>
                      <option value="aprovado" <?= $p['status'] === 'aprovado' ? 'selected' : '' ?>>Aprovado</option>
                      <option value="reprovado"<?= $p['status'] === 'reprovado'? 'selected' : '' ?>>Reprovado</option>
                    </select>
                  </div>
                </div>

                <!-- Ações do card -->
                <div class="pc-actions">
                  <a href="<?= $waUrl ?>" target="_blank" class="btn-icon-sq green" title="WhatsApp">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                      <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
                      <path d="M12 0C5.373 0 0 5.373 0 12c0 2.024.502 3.93 1.382 5.601L0 24l6.545-1.358A11.945 11.945 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.818 9.818 0 01-4.957-1.348l-.356-.211-3.68.764.777-3.585-.231-.369A9.818 9.818 0 1112 21.818z" />
                    </svg>
                  </a>
                  <a href="proposal_edit.php?id=<?= $p['id'] ?>" class="btn-icon-sq gray" title="Editar">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                      <path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7" />
                      <path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z" />
                    </svg>
                  </a>
                  <a href="proposal_view.php?token=<?= $p['public_token'] ?>" target="_blank" class="btn-icon-sq gray" title="Ver">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                      <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                      <circle cx="12" cy="12" r="3" />
                    </svg>
                  </a>
                  <button
                    onclick="confirmDelete('proposals.php?delete=<?= $p['id'] ?>','Excluir a proposta #<?= str_pad($p['number'], 4, '0', STR_PAD_LEFT) ?>?')"
                    class="btn-icon-sq red" title="Excluir">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                      <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
                    </svg>
                  </button>
                </div>
              </div>
            <?php endforeach; ?>

            <!-- Rodapé mobile -->
            <?php
            $totalValue    = array_sum(array_column($proposals, 'total_value'));
            $totalApproved = array_sum(array_column(
              array_filter($proposals, fn($p) => $p['status'] === 'aprovado'),
              'total_value'
            ));
            ?>
            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;
                        padding:12px 4px;font-size:0.82rem;border-top:1px solid var(--gray-200)">
              <span class="text-muted"><?= count($proposals) ?> proposta(s)</span>
              <div style="display:flex;gap:16px;flex-wrap:wrap">
                <span style="color:var(--gray-600)">Total: <strong><?= formatMoney((float) $totalValue) ?></strong></span>
                <span style="color:#059669">Aprovado: <strong><?= formatMoney((float) $totalApproved) ?></strong></span>
              </div>
            </div>
          <?php endif; ?>
        </div>

      </div><!-- /page-content -->
    </div><!-- /main-content -->
  </div><!-- /app-layout -->

  <script src="script.js"></script>
  <script>
    // Atualiza o status via redirect E troca a classe de cor imediatamente
    function applyStatus(select) {
      const id     = select.dataset.id;
      const status = select.value;

      // Remove classes de status anteriores e aplica a nova
      select.className = select.className.replace(/\bs-\w+/g, '').trim();
      select.classList.add('s-' + status);

      window.location.href = 'proposals.php?id=' + id + '&set_status=' + status;
    }
  </script>
</body>

</html>