<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

if (isset($_SESSION["usuario_id"])) {
    header("Location: dashboard.php");
    exit;
}

$erro = "";
$sucesso = false;

// ========== Processar Cadastro - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nome = trim($_POST["nome"] ?? "");
    $nomeUsuario = trim($_POST["nomeUsuario"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $senha = $_POST["senha"] ?? "";
    $confirmarSenha = $_POST["confirmarSenha"] ?? "";

    $nomeConta = trim($_POST["nomeConta"] ?? "");
    $tipoConta = trim($_POST["tipoConta"] ?? "");
    $saldoInicial = $_POST["saldoInicial"] ?? "";

    // ========== Validar Campos - ========== \\

    if (
        empty($nome) ||
        empty($nomeUsuario) ||
        empty($email) ||
        empty($senha) ||
        empty($confirmarSenha) ||
        empty($nomeConta) ||
        $saldoInicial === ""
    ) {
        $erro = "Preencha todos os campos obrigatórios.";

    } elseif (mb_strlen($nome) > 100) {
        $erro = "O nome deve ter no máximo 100 caracteres.";

    } elseif (!preg_match('/^[a-zA-Z0-9._]{3,30}$/', $nomeUsuario)) {
        $erro = "O nome de usuário deve ter entre 3 e 30 caracteres e aceitar apenas letras, números, ponto e underline.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = "Informe um endereço de e-mail válido.";

    } elseif (strlen($senha) < 8) {
        $erro = "A senha deve ter pelo menos 8 caracteres.";

    } elseif ($senha !== $confirmarSenha) {
        $erro = "As senhas não coincidem.";

    } elseif (mb_strlen($nomeConta) > 100) {
        $erro = "O nome da conta deve ter no máximo 100 caracteres.";

    } elseif (!in_array($tipoConta, ["Corrente", "Poupança", "Carteira", "Dinheiro"], true)) {
        $erro = "Selecione um tipo de conta válido.";

    } elseif (!is_numeric($saldoInicial) || (float)$saldoInicial < 0) {
        $erro = "Informe um saldo inicial válido.";

    } else {

        try {

            // ========== Iniciar Transação - ========== \\

            $conexao->begin_transaction();

            // ========== Criptografar Senha - ========== \\

            $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

            // ========== Cadastrar Usuário - ========== \\

            $sqlUsuario = "
                INSERT INTO tb_usuarios (
                    nm_usuario,
                    nm_usuario_login,
                    ds_email,
                    ds_senha
                ) VALUES (?, ?, ?, ?)
            ";

            $stmtUsuario = $conexao->prepare($sqlUsuario);

            if (!$stmtUsuario) {
                throw new Exception("Não foi possível preparar o cadastro.");
            }

            $stmtUsuario->bind_param(
                "ssss",
                $nome,
                $nomeUsuario,
                $email,
                $senhaHash
            );

            if (!$stmtUsuario->execute()) {
                throw new Exception("Não foi possível cadastrar o usuário.");
            }

            $idUsuario = $conexao->insert_id;

            $stmtUsuario->close();

            // ========== Criar Primeira Conta Financeira - ========== \\

            $corConta = "#2563EB";

            $sqlConta = "
                INSERT INTO tb_contas (
                    nm_conta,
                    ds_tipo,
                    vl_saldo_inicial,
                    ds_cor,
                    id_usuario
                ) VALUES (?, ?, ?, ?, ?)
            ";

            $stmtConta = $conexao->prepare($sqlConta);

            if (!$stmtConta) {
                throw new Exception("Não foi possível preparar a criação da conta.");
            }

            $saldoInicial = (float)$saldoInicial;

            $stmtConta->bind_param(
                "ssdsi",
                $nomeConta,
                $tipoConta,
                $saldoInicial,
                $corConta,
                $idUsuario
            );

            if (!$stmtConta->execute()) {
                throw new Exception("Não foi possível criar a primeira conta.");
            }

            $stmtConta->close();

            // ========== Confirmar Cadastro - ========== \\

            $conexao->commit();

            $sucesso = true;

        } catch (Throwable $e) {

            $conexao->rollback();

            if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) {
                $erro = "Este e-mail ou nome de usuário já está cadastrado.";
            } else {
                $erro = "Não foi possível concluir o cadastro. Verifique os dados e tente novamente.";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Criar conta | CashControl</title>

    <link rel="stylesheet" href="css/cadastro.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body>

    <main class="pagina-cadastro">

        <div class="container-cadastro">

             <!-- ========== - Logo - ========== -->

            <div class="logo-container">
                <a href="login.php">
                    <img src="image/logo.png" alt="CashControl">
                </a>
            </div>

             <!-- ========== - Cabeçalho - ========== -->

            <div class="cabecalho">

                <h1>Crie sua conta</h1>

                <p>
                    Comece a organizar sua vida financeira.
                </p>

            </div>

            <?php if ($sucesso): ?>

                <div class="mensagem sucesso">

                    <i class="bi bi-check-circle-fill"></i>

                    <div>
                        <strong>Cadastro realizado!</strong>
                        <span>Sua conta foi criada com sucesso.</span>
                    </div>

                </div>

                <a href="login.php" class="botao-principal">
                    Ir para o login
                    <i class="bi bi-arrow-right"></i>
                </a>

            <?php else: ?>

                <?php if (!empty($erro)): ?>

                    <div class="mensagem erro">
                        <i class="bi bi-exclamation-circle-fill"></i>
                        <span><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                <?php endif; ?>

                <form method="POST" action="cadastro.php">

                     <!-- ========== - Dados Pessoais - ========== -->

                    <div class="secao-formulario">

                        <div class="titulo-secao">
                            <span class="icone-secao">
                                <i class="bi bi-person"></i>
                            </span>

                            <div>
                                <h2>Dados pessoais</h2>
                                <p>Informações da sua conta.</p>
                            </div>
                        </div>

                        <div class="campo">

                            <label for="nome">Nome completo</label>

                            <div class="input-container">
                                <i class="bi bi-person"></i>

                                <input
                                    type="text"
                                    id="nome"
                                    name="nome"
                                    placeholder="Digite seu nome completo"
                                    maxlength="100"
                                    value="<?= htmlspecialchars($_POST["nome"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                        </div>

                        <div class="campo">

                            <label for="nomeUsuario">Nome de usuário</label>

                            <div class="input-container">
                                <i class="bi bi-at"></i>

                                <input
                                    type="text"
                                    id="nomeUsuario"
                                    name="nomeUsuario"
                                    placeholder="Ex: davi.santos"
                                    minlength="3"
                                    maxlength="30"
                                    pattern="[a-zA-Z0-9._]{3,30}"
                                    value="<?= htmlspecialchars($_POST["nomeUsuario"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                            <small>Use letras, números, ponto ou underline.</small>

                        </div>

                        <div class="campo">

                            <label for="email">E-mail</label>

                            <div class="input-container">
                                <i class="bi bi-envelope"></i>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    placeholder="seuemail@exemplo.com"
                                    value="<?= htmlspecialchars($_POST["email"] ?? "", ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                        </div>

                        <div class="campo">

                            <label for="senha">Senha</label>

                            <div class="input-container">
                                <i class="bi bi-lock"></i>

                                <input
                                    type="password"
                                    id="senha"
                                    name="senha"
                                    placeholder="Crie uma senha"
                                    minlength="8"
                                    required
                                >

                                <button
                                    type="button"
                                    class="botao-olho"
                                    onclick="alternarSenha('senha', this)"
                                    aria-label="Mostrar senha"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                            <small>A senha deve ter pelo menos 8 caracteres.</small>

                        </div>

                        <div class="campo">

                            <label for="confirmarSenha">Confirmar senha</label>

                            <div class="input-container">
                                <i class="bi bi-lock-fill"></i>

                                <input
                                    type="password"
                                    id="confirmarSenha"
                                    name="confirmarSenha"
                                    placeholder="Digite sua senha novamente"
                                    minlength="8"
                                    required
                                >

                                <button
                                    type="button"
                                    class="botao-olho"
                                    onclick="alternarSenha('confirmarSenha', this)"
                                    aria-label="Mostrar senha"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                        </div>

                    </div>

                    <!-- ========== - Primeira Conta - ========== -->

                    <div class="secao-formulario">

                        <div class="titulo-secao">

                            <span class="icone-secao">
                                <i class="bi bi-wallet2"></i>
                            </span>

                            <div>
                                <h2>Primeira conta financeira</h2>
                                <p>Configure sua primeira conta.</p>
                            </div>

                        </div>

                        <div class="campo">

                            <label for="nomeConta">Nome da conta</label>

                            <div class="input-container">
                                <i class="bi bi-wallet"></i>

                                <input
                                    type="text"
                                    id="nomeConta"
                                    name="nomeConta"
                                    placeholder="Ex: Conta Principal"
                                    maxlength="100"
                                    value="<?= htmlspecialchars($_POST["nomeConta"] ?? "Conta Principal", ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                        </div>

                        <div class="campo">

                            <label for="tipoConta">Tipo de conta</label>

                            <div class="input-container">
                                <i class="bi bi-bank"></i>

                                <select id="tipoConta" name="tipoConta" required>

                                    <option value="Corrente" <?= ($_POST["tipoConta"] ?? "Corrente") === "Corrente" ? "selected" : "" ?>>
                                        Conta corrente
                                    </option>

                                    <option value="Poupança" <?= ($_POST["tipoConta"] ?? "") === "Poupança" ? "selected" : "" ?>>
                                        Poupança
                                    </option>

                                    <option value="Carteira" <?= ($_POST["tipoConta"] ?? "") === "Carteira" ? "selected" : "" ?>>
                                        Carteira
                                    </option>

                                    <option value="Dinheiro" <?= ($_POST["tipoConta"] ?? "") === "Dinheiro" ? "selected" : "" ?>>
                                        Dinheiro
                                    </option>

                                </select>

                            </div>

                        </div>

                        <div class="campo">

                            <label for="saldoInicial">Saldo inicial</label>

                            <div class="input-container">
                                <i class="bi bi-currency-dollar"></i>

                                <input
                                    type="number"
                                    id="saldoInicial"
                                    name="saldoInicial"
                                    placeholder="0,00"
                                    min="0"
                                    step="0.01"
                                    value="<?= htmlspecialchars($_POST["saldoInicial"] ?? "0.00", ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                            <small>Você poderá alterar esse valor posteriormente.</small>

                        </div>

                    </div>

                     <!-- ========== - Termos - ========== -->

                    <div class="aviso-seguranca">

                        <i class="bi bi-shield-check"></i>

                        <p>
                            Seus dados serão armazenados com segurança.
                            Sua senha será protegida por criptografia.
                        </p>

                    </div>

                     <!-- ========== - Botão - ========== -->

                    <button type="submit" class="botao-principal">

                        Criar minha conta

                        <i class="bi bi-arrow-right"></i>

                    </button>

                </form>

                 <!-- ========== - Login - ========== -->

                <div class="rodape-formulario">

                    Já possui uma conta?

                    <a href="login.php">Entrar</a>

                </div>

            <?php endif; ?>

            <footer>
                © <?= date("Y") ?> CashControl. Todos os direitos reservados.
            </footer>

        </div>

    </main>

    <script>

        // ========== - Mostrar / Ocultar Senha - ========== \\

        function alternarSenha(id, botao) {

            const campo = document.getElementById(id);
            const icone = botao.querySelector("i");

            if (campo.type === "password") {

                campo.type = "text";
                icone.classList.replace("bi-eye", "bi-eye-slash");

            } else {

                campo.type = "password";
                icone.classList.replace("bi-eye-slash", "bi-eye");

            }

        }

    </script>

</body>
</html>