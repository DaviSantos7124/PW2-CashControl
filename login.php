<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

// ========== - Verificar Sessão - ========== \\

if (isset($_SESSION["usuario_id"])) {
    header("Location: dashboard.php");
    exit;
}

// ========== - Variáveis - ========== \\

$erro = "";
$email = "";

// ========== - Processar Login - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $senhaLogin = $_POST["senha"] ?? "";

    if (empty($email) || empty($senhaLogin)) {

        $erro = "Preencha todos os campos.";

    } else {

        try {

            $sql = "SELECT
                        cd_usuario,
                        nm_usuario,
                        nm_usuario_login,
                        ds_email,
                        ds_senha,
                        ds_status
                    FROM tb_usuarios
                    WHERE ds_email = ?
                    LIMIT 1";

            $stmt = $conexao->prepare($sql);

            if (!$stmt) {
                throw new Exception("Erro ao preparar consulta.");
            }

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $resultado = $stmt->get_result();

            if ($resultado && $resultado->num_rows === 1) {

                $usuario = $resultado->fetch_assoc();

                if (
                    password_verify($senhaLogin, $usuario["ds_senha"]) &&
                    $usuario["ds_status"] === "Ativo"
                ) {

                    session_regenerate_id(true);

                    $_SESSION["usuario_id"] = $usuario["cd_usuario"];
                    $_SESSION["usuario_nome"] = $usuario["nm_usuario"];
                    $_SESSION["usuario_login"] = $usuario["nm_usuario_login"];
                    $_SESSION["usuario_email"] = $usuario["ds_email"];

                    $stmt->close();

                    header("Location: dashboard.php");
                    exit;

                } else {

                    $erro = "E-mail ou senha incorretos.";

                }

            } else {

                $erro = "E-mail ou senha incorretos.";

            }

            $stmt->close();

        } catch (Throwable $e) {

            $erro = "Não foi possível realizar o login. Tente novamente.";

        }

    }

}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Entrar | CashControl</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="css/login.css">

</head>

<body>

    <main class="pagina-login">

        <div class="login-container">

            <div class="logo-container">

                <img src="image/logo.png" alt="CashControl">

            </div>

            <!-- ========== - Cabeçalho - ========== -->

            <div class="cabecalho-login">

                <h1>Bem-vindo de volta!</h1>

                <p>
                    Entre na sua conta para continuar.
                </p>

            </div>

            <!-- ========== - Erro - ========== -->

            <?php if (!empty($erro)): ?>

                <div class="mensagem-erro">

                    <i class="bi bi-exclamation-circle"></i>

                    <?php echo htmlspecialchars($erro, ENT_QUOTES, 'UTF-8'); ?>

                </div>

            <?php endif; ?>

            <!-- ========== - Formulário - ========== -->

            <form method="POST" action="login.php">

                <div class="campo-grupo">

                    <label for="email">E-mail</label>

                    <div class="campo-input">

                        <i class="bi bi-envelope"></i>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="seuemail@exemplo.com"
                            value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                            autocomplete="email"
                            required
                        >

                    </div>

                </div>

                <div class="campo-grupo">

                    <div class="label-senha">

                        <label for="senha">Senha</label>

                        <a href="#">
                            Esqueceu a senha?
                        </a>

                    </div>

                    <div class="campo-input">

                        <i class="bi bi-lock"></i>

                        <input
                            type="password"
                            id="senha"
                            name="senha"
                            placeholder="Digite sua senha"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            id="mostrarSenha"
                            aria-label="Mostrar senha"
                        >

                            <i class="bi bi-eye"></i>

                        </button>

                    </div>

                </div>

                <button type="submit" class="botao-entrar">

                    Entrar na minha conta

                    <i class="bi bi-arrow-right"></i>

                </button>

            </form>

            <!-- ========== - Cadastro - ========== -->

            <div class="cadastro">

                <span>Não tem uma conta?</span>

                <a href="cadastro.php">Criar conta</a>

            </div>

            <!-- ========== - Rodapé - ========== -->

            <footer class="rodape">

                <i class="bi bi-shield-check"></i>

                Seus dados são protegidos.

            </footer>

        </div>

        <div class="copyright">

            © <?php echo date("Y"); ?> CashControl - Todos os direitos reservados.

        </div>

    </main>

    <script>

        // ========== - Mostrar / Ocultar Senha - ========== \\

        const botaoOlho = document.getElementById("mostrarSenha");
        const campoSenha = document.getElementById("senha");

        botaoOlho.addEventListener("click", function () {

            const visivel = campoSenha.type === "text";

            campoSenha.type = visivel ? "password" : "text";

            this.innerHTML = visivel
                ? '<i class="bi bi-eye"></i>'
                : '<i class="bi bi-eye-slash"></i>';

            this.setAttribute(
                "aria-label",
                visivel ? "Mostrar senha" : "Ocultar senha"
            );

        });

    </script>

</body>

</html>