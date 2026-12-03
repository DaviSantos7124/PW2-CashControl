<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

// ========== - Proteção de Acesso - ========== \\

if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

// ========== - Encerrar Sessão - ========== \\

if (isset($_GET["sair"])) {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit;
}

// ========== - Dados do Usuário - ========== \\

$idUsuario = (int) $_SESSION["usuario_id"];
$loginUsuario = $_SESSION["usuario_login"] ?? "usuario";

// ========== - Funções - ========== \\

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

// ========== - Mensagens - ========== \\

$mensagem = "";
$tipoMensagem = "";

// ========== - Alterar Senha - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["acao"] ?? "") === "senha") {

    $senhaAtual = $_POST["senha_atual"] ?? "";
    $novaSenha = $_POST["nova_senha"] ?? "";
    $confirmarSenha = $_POST["confirmar_senha"] ?? "";

    if ($senhaAtual === "" || $novaSenha === "" || $confirmarSenha === "") {

        $mensagem = "Preencha todos os campos para alterar sua senha.";
        $tipoMensagem = "erro";

    } elseif (strlen($novaSenha) < 8) {

        $mensagem = "A nova senha deve ter pelo menos 8 caracteres.";
        $tipoMensagem = "erro";

    } elseif ($novaSenha !== $confirmarSenha) {

        $mensagem = "A confirmação da nova senha não corresponde.";
        $tipoMensagem = "erro";

    } elseif ($senhaAtual === $novaSenha) {

        $mensagem = "A nova senha deve ser diferente da senha atual.";
        $tipoMensagem = "erro";

    } else {

        try {

            // ========== - Buscar Senha Atual - ========== \\

            $sql = "
                SELECT ds_senha
                FROM tb_usuarios
                WHERE cd_usuario = ?
                LIMIT 1
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param("i", $idUsuario);
            $stmt->execute();

            $resultado = $stmt->get_result();
            $usuario = $resultado->fetch_assoc();

            $stmt->close();

            if (!$usuario || !password_verify($senhaAtual, $usuario["ds_senha"])) {

                $mensagem = "A senha atual está incorreta.";
                $tipoMensagem = "erro";

            } else {

                // ========== - Gerar Hash da Nova Senha - ========== \\

                $senhaHash = password_hash($novaSenha, PASSWORD_DEFAULT);

                // ATUALIZAR SENHA

                $sql = "
                    UPDATE tb_usuarios
                    SET
                        ds_senha = ?,
                        dt_atualizacao = NOW()
                    WHERE cd_usuario = ?
                ";

                $stmt = $conexao->prepare($sql);
                $stmt->bind_param("si", $senhaHash, $idUsuario);
                $stmt->execute();

                $stmt->close();

                $mensagem = "Sua senha foi alterada com sucesso.";
                $tipoMensagem = "sucesso";

            }

        } catch (Throwable $e) {

            $mensagem = "Não foi possível alterar sua senha. Tente novamente.";
            $tipoMensagem = "erro";

        }

    }

}

// ========== - Carregar Dados do Usuário - ========== \\

$usuario = [
    "nm_usuario" => $_SESSION["usuario_nome"] ?? "Usuário",
    "nm_usuario_login" => $loginUsuario,
    "ds_email" => $_SESSION["usuario_email"] ?? ""
];

$erroUsuario = false;

try {

    $sql = "
        SELECT
            nm_usuario,
            nm_usuario_login,
            ds_email
        FROM tb_usuarios
        WHERE cd_usuario = ?
        LIMIT 1
    ";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();

    $resultado = $stmt->get_result();
    $dadosUsuario = $resultado->fetch_assoc();

    if ($dadosUsuario) {
        $usuario = $dadosUsuario;
    } else {
        $erroUsuario = true;
    }

    $stmt->close();

} catch (Throwable $e) {

    $erroUsuario = true;

}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Configurações | CashControl</title>

    <link rel="stylesheet" href="css/configuracoes.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body>

<div class="layout">

    <!-- ========== - Menu Lateral - ========== -->

    <aside class="sidebar">

        <div class="sidebar-logo">

            <a href="dashboard.php">
                <img src="image/logo.png" alt="CashControl">
            </a>

        </div>

        <nav class="menu">

            <a href="dashboard.php" class="menu-item">
                <i class="bi bi-house-door-fill"></i>
                <span>Início</span>
            </a>

            <a href="transacoes.php" class="menu-item">
                <i class="bi bi-arrow-left-right"></i>
                <span>Transações</span>
            </a>

            <a href="orcamento.php" class="menu-item">
                <i class="bi bi-pie-chart"></i>
                <span>Orçamento</span>
            </a>

            <a href="categorias.php" class="menu-item">
                <i class="bi bi-tags-fill"></i>
                <span>Categorias</span>
            </a>
            
            <a href="metas.php" class="menu-item">
                <i class="bi bi-bullseye"></i>
                <span>Metas</span>
            </a>

            <a href="meus_cartoes.php" class="menu-item">
                <i class="bi bi-credit-card-2-front"></i>
                <span>Meus Cartões</span>
            </a>

            <a href="configuracoes.php" class="menu-item ativo">
                <i class="bi bi-gear-fill"></i>
                <span>Configurações</span>
            </a>

            <a href="perfil.php" class="menu-item">
                <i class="bi bi-person-circle"></i>
                <span>Perfil</span>
            </a>

        </nav>

        <div class="sidebar-rodape">

            <div class="sidebar-versao">
                <i class="bi bi-shield-check"></i>
                <span>CashControl</span>
            </div>

            <a href="configuracoes.php?sair=1" class="menu-item sair">
                <i class="bi bi-box-arrow-left"></i>
                <span>Sair da conta</span>
            </a>

        </div>

    </aside>

    <!-- ========== - Área Principal - ========== -->

    <main class="conteudo">

         <!-- ========== - Barra Superior - ========== -->

        <header class="topbar">

            <div class="topbar-titulo">

                <strong>Configurações</strong>

                <span>
                    Gerencie as preferências e a segurança da sua conta.
                </span>

            </div>

            <div class="topbar-acoes">

                <div class="topbar-data">
                    <i class="bi bi-calendar3"></i>
                    <span><?= date("d/m/Y") ?></span>
                </div>

                <button
                    class="botao-notificacao"
                    type="button"
                    aria-label="Notificações"
                    title="Notificações"
                >
                    <i class="bi bi-bell"></i>
                </button>

                <div class="usuario-menu">

                    <div class="usuario-avatar">
                        <i class="bi bi-person-fill"></i>
                    </div>

                    <div class="usuario-identificacao">

                        <strong>@<?= escapar($loginUsuario) ?></strong>
                        <span>Minha conta</span>

                    </div>

                    <i class="bi bi-chevron-down seta-menu"></i>

                    <div class="dropdown-usuario">

                        <a href="perfil.php">
                            <i class="bi bi-person"></i>
                            Meu perfil
                        </a>

                        <a href="configuracoes.php?sair=1">
                            <i class="bi bi-box-arrow-left"></i>
                            Sair
                        </a>

                    </div>

                </div>

            </div>

        </header>

        <!-- ========== - Conteúdo da Página - ========== -->

        <div class="conteudo-interno">

            <!-- ========== - Título - ========== -->

            <section class="boas-vindas">

                <div>

                    <h1>Configurações</h1>

                    <p>
                        Personalize sua experiência e mantenha sua conta protegida.
                    </p>

                </div>

            </section>

            <!-- MENSAGEM -->

            <?php if ($mensagem !== ""): ?>

                <div class="mensagem <?= escapar($tipoMensagem) ?>">

                    <i class="bi <?= $tipoMensagem === "sucesso" ? "bi-check-circle-fill" : "bi-exclamation-circle-fill" ?>"></i>

                    <span><?= escapar($mensagem) ?></span>

                </div>

            <?php endif; ?>

            <!-- ========== - Informações da Conta - ========== -->

            <section class="painel-card secao-configuracao">

                <div class="painel-cabecalho">

                    <div>

                        <h2>
                            <i class="bi bi-person-circle"></i>
                            Informações da conta
                        </h2>

                        <p class="subtitulo-painel">
                            Confira os dados cadastrados no CashControl.
                        </p>

                    </div>

                    <span class="etiqueta-conta">
                        <i class="bi bi-shield-check"></i>
                        Conta ativa
                    </span>

                </div>

                <?php if ($erroUsuario): ?>

                    <div class="estado-vazio">

                        <i class="bi bi-exclamation-circle"></i>

                        <strong>Não foi possível carregar os dados da conta.</strong>

                        <p>Verifique a conexão com o banco de dados.</p>

                    </div>

                <?php else: ?>

                    <div class="informacoes-grid">

                        <div class="informacao-item">

                            <span>Nome completo</span>

                            <div class="informacao-valor">
                                <i class="bi bi-person"></i>
                                <strong><?= escapar($usuario["nm_usuario"]) ?></strong>
                            </div>

                        </div>

                        <div class="informacao-item">

                            <span>Nome de usuário</span>

                            <div class="informacao-valor">
                                <i class="bi bi-at"></i>
                                <strong>@<?= escapar($usuario["nm_usuario_login"]) ?></strong>
                            </div>

                        </div>

                        <div class="informacao-item informacao-email">

                            <span>E-mail</span>

                            <div class="informacao-valor">
                                <i class="bi bi-envelope"></i>
                                <strong><?= escapar($usuario["ds_email"]) ?></strong>
                            </div>

                        </div>

                    </div>

                    <div class="aviso-perfil">

                        <i class="bi bi-info-circle"></i>

                        <span>
                            Para atualizar seus dados pessoais, acesse a área de Perfil.
                        </span>

                        <a href="perfil.php">
                            Acessar perfil
                            <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                <?php endif; ?>

            </section>

            <!-- ========== - Segurança - ========== -->

            <section class="painel-card secao-configuracao">

                <div class="painel-cabecalho">

                    <div>

                        <h2>
                            <i class="bi bi-shield-lock"></i>
                            Segurança
                        </h2>

                        <p class="subtitulo-painel">
                            Mantenha sua conta protegida atualizando sua senha.
                        </p>

                    </div>

                    <div class="icone-seguranca">
                        <i class="bi bi-lock-fill"></i>
                    </div>

                </div>

                <div class="seguranca-introducao">

                    <div class="seguranca-icone">
                        <i class="bi bi-key-fill"></i>
                    </div>

                    <div>

                        <strong>Alterar senha</strong>

                        <p>
                            Escolha uma senha segura com pelo menos 8 caracteres.
                        </p>

                    </div>

                </div>

                <form method="POST" action="configuracoes.php" class="formulario-senha">

                    <input type="hidden" name="acao" value="senha">

                    <div class="campo">

                        <label for="senha_atual">Senha atual</label>

                        <div class="campo-senha">

                            <input
                                type="password"
                                id="senha_atual"
                                name="senha_atual"
                                placeholder="Digite sua senha atual"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="mostrar-senha"
                                data-target="senha_atual"
                                aria-label="Mostrar senha atual"
                            >
                                <i class="bi bi-eye"></i>
                            </button>

                        </div>

                    </div>

                    <div class="campos-duplos">

                        <div class="campo">

                            <label for="nova_senha">Nova senha</label>

                            <div class="campo-senha">

                                <input
                                    type="password"
                                    id="nova_senha"
                                    name="nova_senha"
                                    placeholder="Digite a nova senha"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >

                                <button
                                    type="button"
                                    class="mostrar-senha"
                                    data-target="nova_senha"
                                    aria-label="Mostrar nova senha"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>

                            </div>

                        </div>

                        <div class="campo">

                            <label for="confirmar_senha">Confirmar nova senha</label>

                            <div class="campo-senha">

                                <input
                                    type="password"
                                    id="confirmar_senha"
                                    name="confirmar_senha"
                                    placeholder="Confirme a nova senha"
                                    minlength="8"
                                    autocomplete="new-password"
                                    required
                                >

                                <button
                                    type="button"
                                    class="mostrar-senha"
                                    data-target="confirmar_senha"
                                    aria-label="Mostrar confirmação da senha"
                                >
                                    <i class="bi bi-eye"></i>
                                </button>

                            </div>

                        </div>

                    </div>

                    <div class="requisitos-senha">

                        <i class="bi bi-info-circle"></i>

                        <span>
                            Utilize pelo menos 8 caracteres e evite senhas fáceis de adivinhar.
                        </span>

                    </div>

                    <div class="formulario-acoes">

                        <button type="reset" class="botao-limpar">
                            Limpar campos
                        </button>

                        <button type="submit" class="botao-salvar">
                            <i class="bi bi-check-lg"></i>
                            Atualizar senha
                        </button>

                    </div>

                </form>

            </section>

            <!-- ========== - Preferência - ========== -->

            <section class="painel-card secao-configuracao">

                <div class="painel-cabecalho">

                    <div>

                        <h2>
                            <i class="bi bi-sliders"></i>
                            Preferências
                        </h2>

                        <p class="subtitulo-painel">
                            Informações sobre a personalização do sistema.
                        </p>

                    </div>

                </div>

                <div class="preferencia-item">

                    <div class="preferencia-icone azul">
                        <i class="bi bi-palette"></i>
                    </div>

                    <div class="preferencia-texto">

                        <strong>Aparência do sistema</strong>

                        <p>
                            O CashControl utiliza o tema padrão com fundo claro e detalhes em azul.
                        </p>

                    </div>

                    <span class="preferencia-status">
                        <i class="bi bi-check-circle-fill"></i>
                        Padrão
                    </span>

                </div>

                <div class="preferencia-item">

                    <div class="preferencia-icone verde">
                        <i class="bi bi-bell"></i>
                    </div>

                    <div class="preferencia-texto">

                        <strong>Notificações</strong>

                        <p>
                            As preferências de notificações poderão ser gerenciadas quando essa função estiver disponível nesta versão web.
                        </p>

                    </div>

                    <span class="preferencia-status indisponivel">
                        Em breve
                    </span>

                </div>

            </section>

            <!-- ========== - Rodapé - ========== -->

            <footer class="rodape">

                <span>
                    © <?= date("Y") ?> CashControl - Todos os direitos reservados.
                </span>

            </footer>

        </div>

    </main>

</div>

<script>

// ========== - Mostrar / Ocultar Senha - ========== \\

document.querySelectorAll(".mostrar-senha").forEach(botao => {

    botao.addEventListener("click", () => {

        const campo = document.getElementById(botao.dataset.target);
        const icone = botao.querySelector("i");

        if (campo.type === "password") {

            campo.type = "text";

            icone.classList.remove("bi-eye");
            icone.classList.add("bi-eye-slash");

            botao.setAttribute("aria-label", "Ocultar senha");

        } else {

            campo.type = "password";

            icone.classList.remove("bi-eye-slash");
            icone.classList.add("bi-eye");

            botao.setAttribute("aria-label", "Mostrar senha");

        }

    });

});

// ========== - Validar Confirmação da Senha - ========== \\

document.querySelector(".formulario-senha").addEventListener("submit", function(event) {

    const novaSenha = document.getElementById("nova_senha").value;
    const confirmarSenha = document.getElementById("confirmar_senha").value;

    if (novaSenha !== confirmarSenha) {

        event.preventDefault();

        alert("A confirmação da nova senha não corresponde.");

        document.getElementById("confirmar_senha").focus();

    }

});

</script>

</body>
</html>