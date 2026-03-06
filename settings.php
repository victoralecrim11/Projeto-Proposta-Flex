<?php
// ==============================================
// PROPOSTA FLEX - Configurações
// ==============================================

require_once 'auth.php';
require_once 'db.php';
requireLogin();

$db = getDB();
$userId = currentUserId();
$user = currentUser();

// Reload fresh from DB
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

// Handle account update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $companyName = trim($_POST['company_name'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $whatsapp = trim($_POST['whatsapp'] ?? '');

        if (!$companyName || !$name) {
            setFlash('error', 'Nome da empresa e nome do usuário são obrigatórios.');
        } else {
            $stmt = $db->prepare("UPDATE users SET company_name=?, name=?, whatsapp=?, updated_at=NOW() WHERE id=?");
            $stmt->execute([$companyName, $name, $whatsapp, $userId]);
            refreshUserSession();
            setFlash('success', 'Dados atualizados com sucesso!');
        }
        header('Location: settings.php#profile');
        exit;
    }

    if ($action === 'update_password') {
        $currentPwd = $_POST['current_password'] ?? '';
        $newPwd = $_POST['new_password'] ?? '';
        $newPwd2 = $_POST['new_password2'] ?? '';

        if (!$currentPwd || !$newPwd || !$newPwd2) {
            setFlash('error', 'Preencha todos os campos de senha.');
        } elseif (!password_verify($currentPwd, $user['password'])) {
            setFlash('error', 'Senha atual incorreta.');
        } elseif (strlen($newPwd) < 6) {
            setFlash('error', 'A nova senha deve ter no mínimo 6 caracteres.');
        } elseif ($newPwd !== $newPwd2) {
            setFlash('error', 'As novas senhas não coincidem.');
        } else {
            $hash = password_hash($newPwd, PASSWORD_DEFAULT);
            $stmt = $db->prepare("UPDATE users SET password=?, updated_at=NOW() WHERE id=?");
            $stmt->execute([$hash, $userId]);
            setFlash('success', 'Senha alterada com sucesso!');
        }
        header('Location: settings.php#password');
        exit;
    }

    if ($action === 'update_template') {
        $template = trim($_POST['whatsapp_template'] ?? '');
        $stmt = $db->prepare("UPDATE users SET whatsapp_template=?, updated_at=NOW() WHERE id=?");
        $stmt->execute([$template, $userId]);
        refreshUserSession();
        setFlash('success', 'Template de WhatsApp atualizado!');
        header('Location: settings.php#whatsapp');
        exit;
    }
}

// Reload user
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações - Proposta Flex</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <div class="app-layout">
        <?php include 'menu.php'; ?>

        <div class="main-content">
            <div class="topbar">
                <div class="d-flex align-center gap-2">
                    <button class="hamburger" id="hamburger">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2">
                            <line x1="3" y1="6" x2="21" y2="6" />
                            <line x1="3" y1="12" x2="21" y2="12" />
                            <line x1="3" y1="18" x2="21" y2="18" />
                        </svg>
                    </button>
                    <span class="topbar-title">Configurações</span>
                </div>
            </div>

            <div class="page-content" style="max-width:700px">
                <?php if ($flash): ?>
                    <div class="alert alert-<?= $flash['type'] ?>" data-auto-dismiss><?= sanitize($flash['message']) ?>
                    </div>
                <?php endif; ?>

                <!-- Profile -->
                <div class="card" style="margin-bottom:20px" id="profile">
                    <div class="card-header">
                        <span class="card-title">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2"
                                style="vertical-align:middle;margin-right:6px">
                                <path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2" />
                                <circle cx="12" cy="7" r="4" />
                            </svg>
                            Dados da Conta
                        </span>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Nome da Empresa *</label>
                                    <input type="text" name="company_name" class="form-control" required
                                        value="<?= sanitize($user['company_name']) ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Seu Nome *</label>
                                    <input type="text" name="name" class="form-control" required
                                        value="<?= sanitize($user['name']) ?>">
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">E-mail</label>
                                    <input type="email" class="form-control" value="<?= sanitize($user['email']) ?>"
                                        readonly style="background:var(--gray-50);cursor:not-allowed"
                                        title="E-mail não pode ser alterado">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">WhatsApp</label>
                                    <input type="text" name="whatsapp" class="form-control" data-mask="phone"
                                        value="<?= sanitize($user['whatsapp'] ?? '') ?>" placeholder="(11) 99999-9999">
                                </div>
                            </div>
                            <div style="text-align:right">
                                <button type="submit" class="btn btn-primary">Salvar Dados</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Password -->
                <div class="card" style="margin-bottom:20px" id="password">
                    <div class="card-header">
                        <span class="card-title">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2"
                                style="vertical-align:middle;margin-right:6px">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                                <path d="M7 11V7a5 5 0 0110 0v4" />
                            </svg>
                            Alterar Senha
                        </span>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="action" value="update_password">
                            <div class="form-group">
                                <label class="form-label">Senha Atual *</label>
                                <input type="password" name="current_password" class="form-control" required
                                    placeholder="••••••">
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Nova Senha *</label>
                                    <input type="password" name="new_password" class="form-control" required
                                        placeholder="Mín. 6 caracteres">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Confirmar Nova Senha *</label>
                                    <input type="password" name="new_password2" class="form-control" required
                                        placeholder="Repita a nova senha">
                                </div>
                            </div>
                            <div style="text-align:right">
                                <button type="submit" class="btn btn-primary">Alterar Senha</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- WhatsApp Template -->
                <div class="card" id="whatsapp">
                    <div class="card-header">
                        <span class="card-title">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"
                                fill="currentColor" style="vertical-align:middle;margin-right:6px;color:#25d366">
                                <path
                                    d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z" />
                                <path
                                    d="M12 0C5.373 0 0 5.373 0 12c0 2.024.502 3.93 1.382 5.601L0 24l6.545-1.358A11.945 11.945 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 21.818a9.818 9.818 0 01-4.957-1.348l-.356-.211-3.68.764.777-3.585-.231-.369A9.818 9.818 0 1112 21.818z" />
                            </svg>
                            Template de Mensagem WhatsApp
                        </span>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info" style="margin-bottom:16px;font-size:0.82rem">
                            <div><strong>Variáveis disponíveis:</strong></div>
                            <div style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px">
                                <code
                                    style="background:rgba(37,99,235,0.1);padding:2px 8px;border-radius:4px;font-size:0.8rem">#CLIENTE#</code>
                                <code
                                    style="background:rgba(37,99,235,0.1);padding:2px 8px;border-radius:4px;font-size:0.8rem">#PROPOSTA#</code>
                                <code
                                    style="background:rgba(37,99,235,0.1);padding:2px 8px;border-radius:4px;font-size:0.8rem">#VALOR#</code>
                                <code
                                    style="background:rgba(37,99,235,0.1);padding:2px 8px;border-radius:4px;font-size:0.8rem">#LINK#</code>
                            </div>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="action" value="update_template">
                            <div class="form-group">
                                <label class="form-label">Texto da mensagem</label>
                                <textarea id="whatsapp_template" name="whatsapp_template" class="form-control" rows="4"
                                    placeholder="Olá #CLIENTE#! Segue a proposta #PROPOSTA#..."><?= sanitize($user['whatsapp_template'] ?? '') ?></textarea>
                            </div>

                            <div
                                style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:20px">
                                <button type="button" class="btn btn-secondary btn-sm"
                                    onclick="resetTemplate()">Restaurar padrão</button>
                                <button type="submit" class="btn btn-primary">Salvar Template</button>
                            </div>
                        </form>

                        <div class="template-preview-group">
                            <label class="form-label template-preview-label">Exemplo de mensagem enviada:</label>
                            <div class="template-preview-box">
                                <span id="template_preview">Olá #CLIENTE#! Segue a proposta #PROPOSTA# no valor de
                                    #VALOR#: #LINK#</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="script.js"></script>
    <script>
        const templateTextarea = document.getElementById('whatsapp_template');
        const templatePreview = document.getElementById('template_preview');

        // Dados de exemplo (mock) para preview
        const previewData = {
            '#CLIENTE#': 'João Silva',
            '#PROPOSTA#': 'Proposta Comercial',
            '#VALOR#': 'R$ 2.500,00',
            '#LINK#': 'http://localhost/proposta-flex/proposta_publica.php?token=abc123'
        };

        function renderPreview(text) {

            let preview = text;

            // Se estiver vazio, usa padrão
            if (!preview.trim()) {
                preview = 'Olá #CLIENTE#!\nSegue a proposta conforme solicitado.\n\nVocê pode visualizar as informações, além de aprovar ou reprovar a proposta através do link abaixo:\n\n#LINK#\n\nEstou à disposição para qualquer dúvida.';
            }

            // Substituir variáveis
            for (const key in previewData) {
                const value = previewData[key];
                preview = preview.split(key).join(value);
            }

            return preview;
        }

        // Atualiza preview ao digitar
        templateTextarea.addEventListener('input', function () {
            templatePreview.textContent = renderPreview(this.value);
        });

        // Carregar ao abrir
        window.addEventListener('load', function () {
            templatePreview.textContent = renderPreview(templateTextarea.value);
        });

        function resetTemplate() {

            const defaultTemplate =
            `Olá #CLIENTE#!

            Segue a proposta conforme solicitado.

            Você pode visualizar as informações, além de aprovar ou reprovar a proposta através do link abaixo:

            #LINK#

            Estou à disposição para qualquer dúvida.`;

            templateTextarea.value = defaultTemplate;
            templatePreview.textContent = renderPreview(defaultTemplate);
        }
    </script>
</body>

</html>