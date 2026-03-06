<?php
// ==============================================
// PROPOSTA FLEX - Cadastro de Conta
// ==============================================

require_once 'auth.php';
require_once 'db.php';

if (isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$data   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'company_name' => trim($_POST['company_name'] ?? ''),
        'name'         => trim($_POST['name'] ?? ''),
        'email'        => trim($_POST['email'] ?? ''),
        'whatsapp'     => trim($_POST['whatsapp'] ?? ''),
        'password'     => $_POST['password'] ?? '',
        'password2'    => $_POST['password2'] ?? '',
    ];

    if (!$data['company_name']) $errors[] = 'Nome da empresa é obrigatório.';
    if (!$data['name'])         $errors[] = 'Nome do usuário é obrigatório.';
    if (!$data['email'] || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail inválido.';
    if (strlen($data['password']) < 6) $errors[] = 'A senha deve ter no mínimo 6 caracteres.';
    if ($data['password'] !== $data['password2']) $errors[] = 'As senhas não coincidem.';

    if (empty($errors)) {
        $db = getDB();

        // Check duplicate email
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$data['email']]);
        if ($stmt->fetch()) {
            $errors[] = 'Este e-mail já está cadastrado.';
        } else {
            $hash = password_hash($data['password'], PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (company_name, name, email, whatsapp, password) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$data['company_name'], $data['name'], $data['email'], $data['whatsapp'], $hash]);

            setFlash('success', 'Conta criada com sucesso! Faça login para continuar.');
            header('Location: index.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Criar Conta - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card" style="max-width:500px">
        <div class="auth-logo">
            <h1>Proposta<span>Flex</span></h1>
            <p>Crie sua conta gratuitamente</p>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $e): ?>
                    <div><?= sanitize($e) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label class="form-label">Nome da Empresa</label>
                <input type="text" name="company_name" class="form-control"
                       placeholder="Sua Empresa Ltda." value="<?= sanitize($data['company_name'] ?? '') ?>" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Seu Nome</label>
                    <input type="text" name="name" class="form-control"
                           placeholder="João Silva" value="<?= sanitize($data['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">WhatsApp</label>
                    <input type="text" name="whatsapp" class="form-control" data-mask="phone"
                           placeholder="(11) 99999-9999" value="<?= sanitize($data['whatsapp'] ?? '') ?>">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">E-mail</label>
                <input type="email" name="email" class="form-control"
                       placeholder="seu@email.com" value="<?= sanitize($data['email'] ?? '') ?>" required>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Senha</label>
                    <input type="password" name="password" class="form-control"
                           placeholder="Mín. 6 caracteres" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Confirmar Senha</label>
                    <input type="password" name="password2" class="form-control"
                           placeholder="Repita a senha" required>
                </div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%; justify-content:center; padding:11px;">
                Criar Conta
            </button>
        </form>

        <div class="auth-footer">
            Já tem conta? <a href="index.php">Fazer login</a>
        </div>
    </div>
</div>
<script src="script.js"></script>
</body>
</html>
