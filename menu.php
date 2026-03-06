<?php
// ==============================================
// PROPOSTA FLEX - Menu Sidebar
// ==============================================

if (session_status() === PHP_SESSION_NONE) session_start();

$user = $_SESSION['user'] ?? [];
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

$menuItems = [
    ['page' => 'dashboard', 'label' => 'Dashboard', 'icon' => '<path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>'],
    ['page' => 'proposals', 'label' => 'Propostas', 'icon' => '<path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>'],
    ['page' => 'clients', 'label' => 'Clientes', 'icon' => '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/>'],
    ['page' => 'products', 'label' => 'Produtos/Serviços', 'icon' => '<rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 7V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2"/>'],
    ['page' => 'settings', 'label' => 'Configurações', 'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 010 14.14M4.93 4.93a10 10 0 000 14.14"/>'],
];

$userInitial = strtoupper(mb_substr($user['name'] ?? 'U', 0, 1));
?>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <div class="logo-text">Proposta<span>Flex</span></div>
        <div class="logo-subtitle">Gestão de Propostas</div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Menu Principal</div>
        <?php foreach ($menuItems as $item): ?>
            <a href="<?= $item['page'] ?>.php"
               class="nav-item <?= $currentPage === $item['page'] ? 'active' : '' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <?= $item['icon'] ?>
                </svg>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= $userInitial ?></div>
            <div class="sidebar-user-info">
                <div class="user-name"><?= htmlspecialchars($user['name'] ?? '') ?></div>
                <div class="user-company"><?= htmlspecialchars($user['company_name'] ?? '') ?></div>
            </div>
        </div>
        <a href="logout.php" class="btn-logout">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24"
                 fill="none" stroke="currentColor" stroke-width="2">
                <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Sair
        </a>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebar-overlay"></div>
