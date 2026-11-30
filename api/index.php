<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config.php';

$db = getDB();

// Auto-criação segura das tabelas na primeira execução
$db->exec("CREATE TABLE IF NOT EXISTS `rf_admin` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(120) NOT NULL,
  `email` VARCHAR(180) NOT NULL UNIQUE,
  `senha_hash` VARCHAR(255) NOT NULL,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$db->exec("CREATE TABLE IF NOT EXISTS `rf_empresas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(180) NOT NULL,
  `responsavel` VARCHAR(150) DEFAULT NULL,
  `whatsapp` VARCHAR(40) DEFAULT NULL,
  `documento_endereco` VARCHAR(255) DEFAULT NULL,
  `logo_url` LONGTEXT DEFAULT NULL,
  `email_login` VARCHAR(180) NOT NULL UNIQUE,
  `senha_hash` VARCHAR(255) NOT NULL,
  `senha_visivel` VARCHAR(100) DEFAULT NULL,
  `ativo` TINYINT(1) DEFAULT 1,
  `valor_pago` DECIMAL(10,2) DEFAULT 15.00,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$db->exec("CREATE TABLE IF NOT EXISTS `rf_comprovantes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `empresa_id` INT NOT NULL,
  `codigo` VARCHAR(20) NOT NULL,
  `tipo` ENUM('ENTREGA', 'RETIRADA') NOT NULL DEFAULT 'ENTREGA',
  `cliente_nome` VARCHAR(180) NOT NULL,
  `cliente_contato` VARCHAR(120) DEFAULT NULL,
  `item_nome` VARCHAR(255) NOT NULL,
  `valor_status` VARCHAR(120) DEFAULT NULL,
  `observacoes` TEXT DEFAULT NULL,
  `assinatura_base64` LONGTEXT DEFAULT NULL,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_emp_comp` (`empresa_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Garante que o admin padrão exista se a tabela estiver vazia
$qtdAdmin = intval($db->query("SELECT COUNT(*) FROM rf_admin")->fetchColumn());
if ($qtdAdmin === 0) {
    $st = $db->prepare("INSERT INTO rf_admin (nome, email, senha_hash) VALUES (?, ?, ?)");
    $st->execute([ADMIN_NOME_PADRAO, ADMIN_EMAIL_PADRAO, password_hash(ADMIN_SENHA_PADRAO, PASSWORD_BCRYPT)]);
}

$acao = $_GET['acao'] ?? '';
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput ?: '{}', true);
if (!is_array($input)) $input = [];

// 1. SESSÃO ATUAL
if ($acao === 'sessao') {
    if (!empty($_SESSION['rf_role'])) {
        if ($_SESSION['rf_role'] === 'empresa') {
            $st = $db->prepare("SELECT id, nome, responsavel, whatsapp, documento_endereco, logo_url, email_login, ativo FROM rf_empresas WHERE id = ?");
            $st->execute([intval($_SESSION['rf_empresa_id'] ?? 0)]);
            $emp = $st->fetch();
            if (!$emp || intval($emp['ativo']) !== 1) {
                session_destroy();
                jsonResponse(['logado' => false]);
            }
            jsonResponse(['logado' => true, 'role' => 'empresa', 'empresa' => $emp]);
        }
        jsonResponse(['logado' => true, 'role' => 'admin', 'admin' => $_SESSION['rf_admin']]);
    }
    jsonResponse(['logado' => false]);
}

// 2. LOGIN DO ADMIN
if ($acao === 'login_admin') {
    $email = strtolower(trim($input['email'] ?? ''));
    $senha = (string)($input['senha'] ?? '');
    $st = $db->prepare("SELECT * FROM rf_admin WHERE email = ? LIMIT 1");
    $st->execute([$email]);
    $adm = $st->fetch();
    if (!$adm || !password_verify($senha, $adm['senha_hash'])) {
        jsonResponse(['erro' => 'E-mail ou senha do administrador inválidos.'], 401);
    }
    $_SESSION['rf_role'] = 'admin';
    $_SESSION['rf_admin'] = ['id' => intval($adm['id']), 'nome' => $adm['nome'], 'email' => $adm['email']];
    jsonResponse(['status' => 'ok', 'role' => 'admin', 'admin' => $_SESSION['rf_admin']]);
}

// 3. LOGIN DA EMPRESA CLIENTE
if ($acao === 'login_empresa') {
    $email = strtolower(trim($input['email'] ?? ''));
    $senha = (string)($input['senha'] ?? '');
    $st = $db->prepare("SELECT * FROM rf_empresas WHERE email_login = ? LIMIT 1");
    $st->execute([$email]);
    $emp = $st->fetch();
    if (!$emp || !password_verify($senha, $emp['senha_hash'])) {
        jsonResponse(['erro' => 'Login ou senha da empresa incorretos.'], 401);
    }
    if (intval($emp['ativo']) !== 1) {
        jsonResponse(['erro' => 'Acesso suspenso ou aguardando confirmação de pagamento. Fale no WhatsApp (28) 99986-3947.'], 403);
    }
    unset($emp['senha_hash'], $emp['senha_visivel']);
    $_SESSION['rf_role'] = 'empresa';
    $_SESSION['rf_empresa_id'] = intval($emp['id']);
    jsonResponse(['status' => 'ok', 'role' => 'empresa', 'empresa' => $emp]);
}

if ($acao === 'logout') {
    $_SESSION = [];
    session_destroy();
    jsonResponse(['status' => 'ok']);
}

// ============================================================================
// ROTAS EXCLUSIVAS DO ADMIN
// ============================================================================
if (in_array($acao, ['listar_empresas', 'criar_empresa', 'alternar_status_empresa', 'resetar_senha_empresa', 'excluir_empresa', 'alterar_senha_admin'], true)) {
    if (($_SESSION['rf_role'] ?? '') !== 'admin') {
        jsonResponse(['erro' => 'Acesso restrito ao administrador.'], 403);
    }

    if ($acao === 'listar_empresas') {
        $st = $db->query("SELECT e.id, e.nome, e.responsavel, e.whatsapp, e.documento_endereco, e.email_login, e.senha_visivel, e.ativo, e.valor_pago, e.criado_em,
                          (SELECT COUNT(*) FROM rf_comprovantes c WHERE c.empresa_id = e.id) AS total_comprovantes
                          FROM rf_empresas e ORDER BY e.id DESC");
        jsonResponse(['empresas' => $st->fetchAll()]);
    }

    if ($acao === 'criar_empresa') {
        $nome = trim($input['nome'] ?? '');
        $resp = trim($input['responsavel'] ?? '');
        $whats = trim($input['whatsapp'] ?? '');
        $email = strtolower(trim($input['email_login'] ?? ''));
        $senha = trim($input['senha'] ?? '');
        $valor = floatval($input['valor_pago'] ?? 15.00);
        $ativo = isset($input['ativo']) ? (intval($input['ativo']) ? 1 : 0) : 1;

        if (!$nome || !$email || strlen($senha) < 4) {
            jsonResponse(['erro' => 'Preencha o nome da empresa, o login (e-mail/usuário) e a senha (mín. 4 caracteres).'], 400);
        }
        try {
            $st = $db->prepare("INSERT INTO rf_empresas (nome, responsavel, whatsapp, email_login, senha_hash, senha_visivel, ativo, valor_pago) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $st->execute([$nome, $resp, $whats, $email, password_hash($senha, PASSWORD_BCRYPT), $senha, $ativo, $valor]);
            jsonResponse(['status' => 'ok', 'id' => intval($db->lastInsertId())]);
        } catch (PDOException $e) {
            jsonResponse(['erro' => 'Este login/e-mail já está cadastrado para outra empresa.'], 400);
        }
    }

    if ($acao === 'alternar_status_empresa') {
        $id = intval($input['id'] ?? 0);
        $ativo = intval($input['ativo'] ?? 1) ? 1 : 0;
        $db->prepare("UPDATE rf_empresas SET ativo = ? WHERE id = ?")->execute([$ativo, $id]);
        jsonResponse(['status' => 'ok']);
    }

    if ($acao === 'resetar_senha_empresa') {
        $id = intval($input['id'] ?? 0);
        $nova = trim($input['nova_senha'] ?? '');
        if (strlen($nova) < 4) jsonResponse(['erro' => 'Senha muito curta (mínimo 4 caracteres).'], 400);
        $db->prepare("UPDATE rf_empresas SET senha_hash = ?, senha_visivel = ? WHERE id = ?")->execute([password_hash($nova, PASSWORD_BCRYPT), $nova, $id]);
        jsonResponse(['status' => 'ok']);
    }

    if ($acao === 'excluir_empresa') {
        $id = intval($input['id'] ?? 0);
        $db->prepare("DELETE FROM rf_empresas WHERE id = ?")->execute([$id]);
        jsonResponse(['status' => 'ok']);
    }

    if ($acao === 'alterar_senha_admin') {
        $nova = trim($input['nova_senha'] ?? '');
        if (strlen($nova) < 6) jsonResponse(['erro' => 'A nova senha do admin deve ter no mínimo 6 caracteres.'], 400);
        $db->prepare("UPDATE rf_admin SET senha_hash = ? WHERE id = ?")->execute([password_hash($nova, PASSWORD_BCRYPT), intval($_SESSION['rf_admin']['id'])]);
        jsonResponse(['status' => 'ok']);
    }
}

// ============================================================================
// ROTAS DA EMPRESA LOGADA (PERFIL + COMPROVANTES)
// ============================================================================
if (($_SESSION['rf_role'] ?? '') !== 'empresa') {
    jsonResponse(['erro' => 'Sessão expirada. Faça login novamente.'], 401);
}
$empId = intval($_SESSION['rf_empresa_id']);

if ($acao === 'atualizar_perfil_empresa') {
    $nome = trim($input['nome'] ?? '');
    $whats = trim($input['whatsapp'] ?? '');
    $doc = trim($input['documento_endereco'] ?? '');
    $logo = $input['logo_url'] ?? null;
    if (!$nome) jsonResponse(['erro' => 'Nome da empresa é obrigatório.'], 400);
    $db->prepare("UPDATE rf_empresas SET nome = ?, whatsapp = ?, documento_endereco = ?, logo_url = ? WHERE id = ?")
       ->execute([$nome, $whats, $doc, $logo, $empId]);
    jsonResponse(['status' => 'ok']);
}

if ($acao === 'listar_comprovantes') {
    $st = $db->prepare("SELECT id, codigo, tipo, cliente_nome, cliente_contato, item_nome, valor_status, observacoes, assinatura_base64, DATE_FORMAT(criado_em, '%d/%m/%Y • %H:%i') AS data_fmt
                        FROM rf_comprovantes WHERE empresa_id = ? ORDER BY id DESC LIMIT 50");
    $st->execute([$empId]);
    $lista = $st->fetchAll();

    $stCount = $db->prepare("SELECT COUNT(*) FROM rf_comprovantes WHERE empresa_id = ?");
    $stCount->execute([$empId]);
    $proxNum = intval($stCount->fetchColumn()) + 1;
    jsonResponse(['comprovantes' => $lista, 'proximo_codigo' => '#' . str_pad((string)$proxNum, 4, '0', STR_PAD_LEFT)]);
}

if ($acao === 'salvar_comprovante') {
    $codigo = trim($input['codigo'] ?? '#0001');
    $tipo = ($input['tipo'] ?? 'ENTREGA') === 'RETIRADA' ? 'RETIRADA' : 'ENTREGA';
    $cli = trim($input['cliente_nome'] ?? 'Cliente');
    $contato = trim($input['cliente_contato'] ?? '');
    $item = trim($input['item_nome'] ?? 'Item');
    $valor = trim($input['valor_status'] ?? '');
    $obs = trim($input['observacoes'] ?? '');
    $sig = $input['assinatura_base64'] ?? null;

    $st = $db->prepare("INSERT INTO rf_comprovantes (empresa_id, codigo, tipo, cliente_nome, cliente_contato, item_nome, valor_status, observacoes, assinatura_base64) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $st->execute([$empId, $codigo, $tipo, $cli, $contato, $item, $valor, $obs, $sig]);
    jsonResponse(['status' => 'ok', 'id' => intval($db->lastInsertId())]);
}

jsonResponse(['erro' => 'Ação inválida.'], 404);
