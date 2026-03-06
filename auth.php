<?php
// ==============================================
// PROPOSTA FLEX - Autenticação e Sessão
// ==============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin(): void {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

function currentUserId(): int {
    return (int)($_SESSION['user_id'] ?? 0);
}

function currentUser(): array {
    return $_SESSION['user'] ?? [];
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function refreshUserSession(): void {
    require_once 'db.php';
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([currentUserId()]);
    $user = $stmt->fetch();
    if ($user) {
        $_SESSION['user'] = $user;
    }
}

// Helpers de formatação
function formatMoney(float $value): string {
    return 'R$ ' . number_format($value, 2, ',', '.');
}

function formatDate(string $date): string {
    if (empty($date) || $date === '0000-00-00') return '-';
    return date('d/m/Y', strtotime($date));
}

function formatPhone(string $phone): string {
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) === 11) {
        return '(' . substr($phone, 0, 2) . ') ' . substr($phone, 2, 5) . '-' . substr($phone, 7);
    } elseif (strlen($phone) === 10) {
        return '(' . substr($phone, 0, 2) . ') ' . substr($phone, 2, 4) . '-' . substr($phone, 6);
    }
    return $phone;
}

function sanitize(string $str): string {
    return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8');
}

function generateToken(): string {
    return bin2hex(random_bytes(32));
}

function getStatusLabel(string $status): string {
    $labels = [
        'rascunho'  => 'Rascunho',
        'enviado'   => 'Enviado',
        'aprovado'  => 'Aprovado',
        'reprovado' => 'Reprovado',
    ];
    return $labels[$status] ?? $status;
}

function getStatusClass(string $status): string {
    $classes = [
        'rascunho'  => 'status-draft',
        'enviado'   => 'status-sent',
        'aprovado'  => 'status-approved',
        'reprovado' => 'status-rejected',
    ];
    return $classes[$status] ?? '';
}

function getWhatsAppNumber(string $phone): string {
    $clean = preg_replace('/\D/', '', $phone);
    if (strlen($clean) === 11 && substr($clean, 0, 2) !== '55') {
        $clean = '55' . $clean;
    }
    return $clean;
}
