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

function removerFotoLocal($caminho) {

    $prefixo = "uploads/perfil/";

    if (
        !is_string($caminho) ||
        strpos($caminho, $prefixo) !== 0
    ) {
        return;
    }

    $arquivo = basename($caminho);
    $diretorio = __DIR__ . "/uploads/perfil/";
    $caminhoCompleto = $diretorio . $arquivo;

    if (is_file($caminhoCompleto)) {
        @unlink($caminhoCompleto);
    }
}

// ========== - Mensagens - ========== \\

$mensagem = "";
$tipoMensagem = "";

// ========== - Carregar Dados do Usuário - ========== \\

$usuario = [
    "nm_usuario" => $_SESSION["usuario_nome"] ?? "",
    "nm_usuario_login" => $_SESSION["usuario_login"] ?? "",
    "ds_email" => $_SESSION["usuario_email"] ?? "",
    "ds_foto" => ""
];

$erroUsuario = false;

try {

    $sql = "
        SELECT
            nm_usuario,
            nm_usuario_login,
            ds_email,
            ds_foto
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

// ========== - Atualizar Perfil - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["acao"] ?? "") === "atualizar_perfil") {

    $nome = trim($_POST["nome"] ?? "");
    $nomeUsuarioNovo = trim($_POST["nome_usuario"] ?? "");
    $email = trim($_POST["email"] ?? "");

    if ($nome === "" || $nomeUsuarioNovo === "" || $email === "") {

        $mensagem = "Preencha todos os campos obrigatórios.";
        $tipoMensagem = "erro";

    } elseif (mb_strlen($nome) < 3 || mb_strlen($nome) > 100) {

        $mensagem = "O nome deve ter entre 3 e 100 caracteres.";
        $tipoMensagem = "erro";

    } elseif (!preg_match('/^[a-zA-Z0-9_.]{3,30}$/', $nomeUsuarioNovo)) {

        $mensagem = "O nome de usuário deve ter de 3 a 30 caracteres e conter apenas letras, números, ponto ou underline.";
        $tipoMensagem = "erro";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $mensagem = "Informe um endereço de e-mail válido.";
        $tipoMensagem = "erro";

    } elseif (mb_strlen($email) > 150) {

        $mensagem = "O e-mail informado é muito longo.";
        $tipoMensagem = "erro";

    } else {

        try {

            // ========== - Verificar se Login ou Email já estão em uso - ========== \\

            $sql = "
                SELECT cd_usuario
                FROM tb_usuarios
                WHERE (nm_usuario_login = ? OR ds_email = ?)
                AND cd_usuario <> ?
                LIMIT 1
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param("ssi", $nomeUsuarioNovo, $email, $idUsuario);
            $stmt->execute();

            $resultado = $stmt->get_result();
            $duplicado = $resultado->fetch_assoc();

            $stmt->close();

            if ($duplicado) {

                $mensagem = "Esse nome de usuário ou e-mail já está sendo utilizado.";
                $tipoMensagem = "erro";

            } else {

                $fotoAtual = $usuario["ds_foto"] ?? "";
                $novaFoto = $fotoAtual;
                $fotoEnviada = false;

                // ========== - Verificar Envio de Foto - ========== \\

                if (
                    isset($_FILES["foto"]) &&
                    $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE
                ) {

                    if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {

                        throw new RuntimeException("Não foi possível receber a imagem enviada.");

                    }

                    if ($_FILES["foto"]["size"] > 3 * 1024 * 1024) {

                        throw new RuntimeException("A imagem deve ter no máximo 3 MB.");

                    }

                    $informacoesImagem = @getimagesize($_FILES["foto"]["tmp_name"]);

                    if ($informacoesImagem === false) {

                        throw new RuntimeException("O arquivo enviado não é uma imagem válida.");

                    }

                    $mime = $informacoesImagem["mime"] ?? "";

                    $tiposPermitidos = [
                        "image/jpeg" => "jpg",
                        "image/png" => "png",
                        "image/webp" => "webp"
                    ];

                    if (!isset($tiposPermitidos[$mime])) {

                        throw new RuntimeException("Utilize uma imagem JPG, PNG ou WEBP.");

                    }

                    // ========== - Criar Diretório de Fotos - ========== \\

                    $diretorioFotos = __DIR__ . "/uploads/perfil/";

                    if (
                        !is_dir($diretorioFotos) &&
                        !mkdir($diretorioFotos, 0755, true)
                    ) {

                        throw new RuntimeException("Não foi possível preparar o diretório de imagens.");

                    }

                    // ========== - Nome Aleatório para o Arquivo - ========== \\

                    $nomeArquivo = bin2hex(random_bytes(16)) . "." . $tiposPermitidos[$mime];

                    $destino = $diretorioFotos . $nomeArquivo;

                    if (!move_uploaded_file($_FILES["foto"]["tmp_name"], $destino)) {

                        throw new RuntimeException("Não foi possível salvar a imagem.");

                    }

                    $novaFoto = "uploads/perfil/" . $nomeArquivo;
                    $fotoEnviada = true;

                }

                // ========== - Atualizar Dados - ========== \\

                $sql = "
                    UPDATE tb_usuarios
                    SET
                        nm_usuario = ?,
                        nm_usuario_login = ?,
                        ds_email = ?,
                        ds_foto = ?,
                        dt_atualizacao = NOW()
                    WHERE cd_usuario = ?
                ";

                $stmt = $conexao->prepare($sql);
                $stmt->bind_param(
                    "ssssi",
                    $nome,
                    $nomeUsuarioNovo,
                    $email,
                    $novaFoto,
                    $idUsuario
                );

                $stmt->execute();
                $stmt->close();

                // ========== - Remover Foto Antiga após Atualizar - ========== \\

                if ($fotoEnviada && $fotoAtual !== "") {
                    removerFotoLocal($fotoAtual);
                }

                // ========== - Atualizar Sessão - ========== \\

                $_SESSION["usuario_nome"] = $nome;
                $_SESSION["usuario_login"] = $nomeUsuarioNovo;
                $_SESSION["usuario_email"] = $email;

                $loginUsuario = $nomeUsuarioNovo;

                $mensagem = "Seus dados foram atualizados com sucesso.";
                $tipoMensagem = "sucesso";

            }

        } catch (Throwable $e) {

            $mensagem = $e instanceof RuntimeException
                ? $e->getMessage()
                : "Não foi possível atualizar seu perfil. Tente novamente.";

            $tipoMensagem = "erro";

        }

    }

    // ========== - Recarregar Dados Atualizados - ========== \\

    try {

        $sql = "
            SELECT
                nm_usuario,
                nm_usuario_login,
                ds_email,
                ds_foto
            FROM tb_usuarios
            WHERE cd_usuario = ?
            LIMIT 1
        ";

        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("i", $idUsuario);
        $stmt->execute();

        $resultado = $stmt->get_result();
        $dadosAtualizados = $resultado->fetch_assoc();

        if ($dadosAtualizados) {
            $usuario = $dadosAtualizados;
        }

        $stmt->close();

    } catch (Throwable $e) {

        $erroUsuario = true;

    }

}

// ========== - Remover Foto de Perfil - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["acao"] ?? "") === "remover_foto") {

    try {

        $fotoAtual = $usuario["ds_foto"] ?? "";

        $sql = "
            UPDATE tb_usuarios
            SET
                ds_foto = NULL,
                dt_atualizacao = NOW()
            WHERE cd_usuario = ?
        ";

        $stmt = $conexao->prepare($sql);
        $stmt->bind_param("i", $idUsuario);
        $stmt->execute();
        $stmt->close();

        removerFotoLocal($fotoAtual);

        $usuario["ds_foto"] = "";

        $mensagem = "Foto de perfil removida com sucesso.";
        $tipoMensagem = "sucesso";

    } catch (Throwable $e) {

        $mensagem = "Não foi possível remover sua foto.";
        $tipoMensagem = "erro";

    }

}

// ========== - Informações Visuais - ========== \\

$nomeExibicao = $usuario["nm_usuario"] ?: "Usuário";
$loginExibicao = $usuario["nm_usuario_login"] ?: "usuario";

$fotoPerfil = trim((string)($usuario["ds_foto"] ?? ""));

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Perfil | CashControl</title>

    <link rel="stylesheet" href="css/perfil.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body>

<div class="layout">

    <!-- =================================================
         MENU LATERAL
    ================================================== -->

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

            <a href="configuracoes.php" class="menu-item">
                <i class="bi bi-gear"></i>
                <span>Configurações</span>
            </a>

            <a href="perfil.php" class="menu-item ativo">
                <i class="bi bi-person-circle"></i>
                <span>Perfil</span>
            </a>

        </nav>

        <div class="sidebar-rodape">

            <div class="sidebar-versao">
                <i class="bi bi-shield-check"></i>
                <span>CashControl</span>
            </div>

            <a href="perfil.php?sair=1" class="menu-item sair">
                <i class="bi bi-box-arrow-left"></i>
                <span>Sair da conta</span>
            </a>

        </div>

    </aside>

    <!-- =================================================
         ÁREA PRINCIPAL
    ================================================== -->

    <main class="conteudo">

        <!-- BARRA SUPERIOR -->

        <header class="topbar">

            <div class="topbar-titulo">

                <strong>Meu perfil</strong>

                <span>
                    Gerencie suas informações pessoais.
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

                        <?php if ($fotoPerfil !== ""): ?>

                            <img src="<?= escapar($fotoPerfil) ?>" alt="Foto do usuário">

                        <?php else: ?>

                            <i class="bi bi-person-fill"></i>

                        <?php endif; ?>

                    </div>

                    <div class="usuario-identificacao">

                        <strong>@<?= escapar($loginExibicao) ?></strong>
                        <span>Minha conta</span>

                    </div>

                    <i class="bi bi-chevron-down seta-menu"></i>

                    <div class="dropdown-usuario">

                        <a href="perfil.php">
                            <i class="bi bi-person"></i>
                            Meu perfil
                        </a>

                        <a href="perfil.php?sair=1">
                            <i class="bi bi-box-arrow-left"></i>
                            Sair
                        </a>

                    </div>

                </div>

            </div>

        </header>

        <!-- =================================================
             CONTEÚDO DO PERFIL
        ================================================== -->

        <div class="conteudo-interno">

            <!-- TÍTULO -->

            <section class="boas-vindas">

                <div>

                    <h1>Meu perfil</h1>

                    <p>
                        Mantenha suas informações pessoais sempre atualizadas.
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

            <?php if ($erroUsuario): ?>

                <section class="painel-card estado-erro">

                    <i class="bi bi-exclamation-circle"></i>

                    <strong>Não foi possível carregar seu perfil.</strong>

                    <p>Verifique a conexão com o banco de dados.</p>

                </section>

            <?php else: ?>

                <!-- =================================================
                     CABEÇALHO DO PERFIL
                ================================================== -->

                <section class="painel-card perfil-cabecalho">

                    <div class="perfil-identidade">

                        <div class="perfil-foto">

                            <?php if ($fotoPerfil !== ""): ?>

                                <img
                                    src="<?= escapar($fotoPerfil) ?>"
                                    alt="Foto de perfil"
                                    id="previewFoto"
                                >

                            <?php else: ?>

                                <div class="foto-padrao" id="previewPadrao">
                                    <i class="bi bi-person-fill"></i>
                                </div>

                            <?php endif; ?>

                            <span class="status-perfil"></span>

                        </div>

                        <div class="perfil-identificacao">

                            <h2><?= escapar($nomeExibicao) ?></h2>

                            <span>@<?= escapar($loginExibicao) ?></span>

                            <small>
                                <i class="bi bi-shield-check"></i>
                                Conta CashControl
                            </small>

                        </div>

                    </div>

                    <div class="perfil-selo">
                        <i class="bi bi-person-check-fill"></i>
                        Meu perfil
                    </div>

                </section>

                <!-- =================================================
                     FORMULÁRIO DE EDIÇÃO
                ================================================== -->

                <form
                    method="POST"
                    action="perfil.php"
                    enctype="multipart/form-data"
                    class="formulario-perfil"
                    id="formularioPerfil"
                >

                    <input type="hidden" name="acao" value="atualizar_perfil">

                    <!-- FOTO -->

                    <section class="painel-card secao-perfil">

                        <div class="painel-cabecalho">

                            <div>

                                <h2>
                                    <i class="bi bi-camera"></i>
                                    Foto de perfil
                                </h2>

                                <p class="subtitulo-painel">
                                    Escolha uma imagem para representar sua conta.
                                </p>

                            </div>

                        </div>

                        <div class="foto-area">

                            <div class="foto-area-preview">

                                <?php if ($fotoPerfil !== ""): ?>

                                    <img
                                        src="<?= escapar($fotoPerfil) ?>"
                                        alt="Foto atual"
                                        id="fotoGrandePreview"
                                    >

                                <?php else: ?>

                                    <div class="foto-grande-padrao" id="fotoGrandePadrao">
                                        <i class="bi bi-person-fill"></i>
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="foto-area-info">

                                <strong>Personalize sua foto</strong>

                                <p>
                                    Selecione uma imagem JPG, PNG ou WEBP de até 3 MB.
                                </p>

                                <div class="foto-botoes">

                                    <label for="foto" class="botao-foto">

                                        <i class="bi bi-upload"></i>
                                        Escolher imagem

                                    </label>

                                    <?php if ($fotoPerfil !== ""): ?>

                                        <button
                                            type="button"
                                            class="botao-remover-foto"
                                            id="botaoRemoverFoto"
                                        >
                                            <i class="bi bi-trash3"></i>
                                            Remover foto
                                        </button>

                                    <?php endif; ?>

                                </div>

                                <input
                                    type="file"
                                    name="foto"
                                    id="foto"
                                    accept="image/jpeg,image/png,image/webp"
                                    hidden
                                >

                                <span class="nome-arquivo" id="nomeArquivo">
                                    Nenhuma imagem selecionada
                                </span>

                            </div>

                        </div>

                    </section>

                    <!-- DADOS PESSOAIS -->

                    <section class="painel-card secao-perfil">

                        <div class="painel-cabecalho">

                            <div>

                                <h2>
                                    <i class="bi bi-person-vcard"></i>
                                    Dados pessoais
                                </h2>

                                <p class="subtitulo-painel">
                                    Atualize as informações cadastradas na sua conta.
                                </p>

                            </div>

                        </div>

                        <div class="campos-grid">

                            <div class="campo campo-completo">

                                <label for="nome">Nome completo</label>

                                <div class="campo-input">

                                    <i class="bi bi-person"></i>

                                    <input
                                        type="text"
                                        id="nome"
                                        name="nome"
                                        value="<?= escapar($usuario["nm_usuario"]) ?>"
                                        placeholder="Digite seu nome completo"
                                        maxlength="100"
                                        required
                                    >

                                </div>

                            </div>

                            <div class="campo">

                                <label for="nome_usuario">Nome de usuário</label>

                                <div class="campo-input">

                                    <i class="bi bi-at"></i>

                                    <input
                                        type="text"
                                        id="nome_usuario"
                                        name="nome_usuario"
                                        value="<?= escapar($usuario["nm_usuario_login"]) ?>"
                                        placeholder="Seu nome de usuário"
                                        minlength="3"
                                        maxlength="30"
                                        pattern="[a-zA-Z0-9_.]+"
                                        required
                                    >

                                </div>

                                <small>Use letras, números, ponto ou underline.</small>

                            </div>

                            <div class="campo">

                                <label for="email">E-mail</label>

                                <div class="campo-input">

                                    <i class="bi bi-envelope"></i>

                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        value="<?= escapar($usuario["ds_email"]) ?>"
                                        placeholder="Digite seu e-mail"
                                        maxlength="150"
                                        required
                                    >

                                </div>

                            </div>

                        </div>

                        <div class="formulario-acoes">

                            <button type="reset" class="botao-cancelar">
                                Cancelar alterações
                            </button>

                            <button type="submit" class="botao-salvar">
                                <i class="bi bi-check-lg"></i>
                                Salvar alterações
                            </button>

                        </div>

                    </section>

                </form>

            <?php endif; ?>

            <!-- =================================================
                 RODAPÉ
            ================================================== -->

            <footer class="rodape">

                <span>
                    © <?= date("Y") ?> CashControl - Todos os direitos reservados.
                </span>

            </footer>

        </div>

    </main>

</div>

<!-- =====================================================
     JAVASCRIPT
===================================================== -->

<script>

// =====================================================
// PRÉ-VISUALIZAÇÃO DA FOTO
// =====================================================

const campoFoto = document.getElementById("foto");
const nomeArquivo = document.getElementById("nomeArquivo");

if (campoFoto) {

    campoFoto.addEventListener("change", function() {

        const arquivo = this.files[0];

        if (!arquivo) {
            nomeArquivo.textContent = "Nenhuma imagem selecionada";
            return;
        }

        const tiposPermitidos = [
            "image/jpeg",
            "image/png",
            "image/webp"
        ];

        if (!tiposPermitidos.includes(arquivo.type)) {

            alert("Selecione uma imagem JPG, PNG ou WEBP.");

            this.value = "";

            nomeArquivo.textContent = "Nenhuma imagem selecionada";

            return;

        }

        if (arquivo.size > 3 * 1024 * 1024) {

            alert("A imagem deve ter no máximo 3 MB.");

            this.value = "";

            nomeArquivo.textContent = "Nenhuma imagem selecionada";

            return;

        }

        nomeArquivo.textContent = arquivo.name;

        const leitor = new FileReader();

        leitor.onload = function(evento) {

            let imagem = document.getElementById("fotoGrandePreview");

            if (!imagem) {

                const padrao = document.getElementById("fotoGrandePadrao");

                if (padrao) {
                    imagem = document.createElement("img");
                    imagem.id = "fotoGrandePreview";
                    imagem.alt = "Pré-visualização da foto";
                    padrao.replaceWith(imagem);
                }

            }

            if (imagem) {
                imagem.src = evento.target.result;
            }

            const imagemTopo = document.querySelector(".usuario-avatar img");

            if (imagemTopo) {
                imagemTopo.src = evento.target.result;
            }

            const previewTopo = document.querySelector(".usuario-avatar");

            if (previewTopo && !imagemTopo) {

                previewTopo.innerHTML = "";

                const novaImagem = document.createElement("img");
                novaImagem.src = evento.target.result;
                novaImagem.alt = "Foto do usuário";

                previewTopo.appendChild(novaImagem);

            }

            const imagemCabecalho = document.getElementById("previewFoto");

            if (imagemCabecalho) {

                imagemCabecalho.src = evento.target.result;

            } else {

                const padraoCabecalho = document.getElementById("previewPadrao");

                if (padraoCabecalho) {

                    const novaImagem = document.createElement("img");

                    novaImagem.id = "previewFoto";
                    novaImagem.src = evento.target.result;
                    novaImagem.alt = "Foto de perfil";

                    padraoCabecalho.replaceWith(novaImagem);

                }

            }

        };

        leitor.readAsDataURL(arquivo);

    });

}

// =====================================================
// CANCELAR ALTERAÇÕES
// =====================================================

const formulario = document.getElementById("formularioPerfil");

if (formulario) {

    formulario.addEventListener("reset", function() {

        setTimeout(() => {

            if (nomeArquivo) {
                nomeArquivo.textContent = "Nenhuma imagem selecionada";
            }

            if (campoFoto) {
                campoFoto.value = "";
            }

            const imagemOriginal = <?= json_encode($fotoPerfil) ?>;

            const imagemPreview = document.getElementById("fotoGrandePreview");

            if (imagemPreview && imagemOriginal) {
                imagemPreview.src = imagemOriginal;
            }

            const imagemCabecalho = document.getElementById("previewFoto");

            if (imagemCabecalho && imagemOriginal) {
                imagemCabecalho.src = imagemOriginal;
            }

            const imagemTopo = document.querySelector(".usuario-avatar img");

            if (imagemTopo && imagemOriginal) {
                imagemTopo.src = imagemOriginal;
            }

        }, 0);

    });

}

// =====================================================
// REMOVER FOTO
// =====================================================

const botaoRemover = document.getElementById("botaoRemoverFoto");

if (botaoRemover) {

    botaoRemover.addEventListener("click", function() {

        if (confirm("Tem certeza de que deseja remover sua foto de perfil?")) {

            const formularioRemocao = document.createElement("form");

            formularioRemocao.method = "POST";
            formularioRemocao.action = "perfil.php";

            const acao = document.createElement("input");

            acao.type = "hidden";
            acao.name = "acao";
            acao.value = "remover_foto";

            formularioRemocao.appendChild(acao);

            document.body.appendChild(formularioRemocao);

            formularioRemocao.submit();

        }

    });

}

</script>

</body>
</html>