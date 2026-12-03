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

// DADOS DO USUÁRIO

$idUsuario = (int) $_SESSION["usuario_id"];
$loginUsuario = $_SESSION["usuario_login"] ?? "usuario";

// ========== - Funções - ========== \\

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

// ========== - Mensagens - ========== \\

$mensagem = "";
$tipoMensagem = "";

// ========== - Cadastrar / Editar / Excluir - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $acao = $_POST["acao"] ?? "";

    // ========== - Cadastrar Categoria - ========== \\

    if ($acao === "cadastrar") {

        $nome = trim($_POST["nome"] ?? "");
        $tipo = $_POST["tipo"] ?? "";
        $cor = $_POST["cor"] ?? "#168BFF";

        if ($nome === "") {

            $mensagem = "Informe o nome da categoria.";
            $tipoMensagem = "erro";

        } elseif (strlen($nome) > 80) {

            $mensagem = "O nome deve ter no máximo 80 caracteres.";
            $tipoMensagem = "erro";

        } elseif (!in_array($tipo, ["Receita", "Despesa"], true)) {

            $mensagem = "Selecione um tipo válido.";
            $tipoMensagem = "erro";

        } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor)) {

            $mensagem = "Selecione uma cor válida.";
            $tipoMensagem = "erro";

        } else {

            try {

                $sql = "
                    INSERT INTO tb_categorias
                    (id_usuario, nm_categoria, ds_tipo, ds_cor)
                    VALUES (?, ?, ?, ?)
                ";

                $stmt = $conexao->prepare($sql);

                $stmt->bind_param(
                    "isss",
                    $idUsuario,
                    $nome,
                    $tipo,
                    $cor
                );

                $stmt->execute();
                $stmt->close();

                header("Location: categorias.php?sucesso=cadastrada");
                exit;

            } catch (Throwable $e) {

                $mensagem = "Não foi possível cadastrar. Verifique se já existe uma categoria com esse nome e tipo.";
                $tipoMensagem = "erro";

            }
        }
    }

    // ========== - Editar Categoria - ========== \\

    elseif ($acao === "editar") {

        $idCategoria = (int)($_POST["id_categoria"] ?? 0);
        $nome = trim($_POST["nome"] ?? "");
        $tipo = $_POST["tipo"] ?? "";
        $cor = $_POST["cor"] ?? "#168BFF";

        if ($idCategoria <= 0) {

            $mensagem = "Categoria inválida.";
            $tipoMensagem = "erro";

        } elseif ($nome === "") {

            $mensagem = "Informe o nome da categoria.";
            $tipoMensagem = "erro";

        } elseif (strlen($nome) > 80) {

            $mensagem = "O nome deve ter no máximo 80 caracteres.";
            $tipoMensagem = "erro";

        } elseif (!in_array($tipo, ["Receita", "Despesa"], true)) {

            $mensagem = "Selecione um tipo válido.";
            $tipoMensagem = "erro";

        } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor)) {

            $mensagem = "Selecione uma cor válida.";
            $tipoMensagem = "erro";

        } else {

            try {

                $sql = "
                    UPDATE tb_categorias
                    SET
                        nm_categoria = ?,
                        ds_tipo = ?,
                        ds_cor = ?
                    WHERE cd_categoria = ?
                    AND id_usuario = ?
                ";

                $stmt = $conexao->prepare($sql);

                $stmt->bind_param(
                    "sssii",
                    $nome,
                    $tipo,
                    $cor,
                    $idCategoria,
                    $idUsuario
                );

                $stmt->execute();
                $stmt->close();

                header("Location: categorias.php?sucesso=editada");
                exit;

            } catch (Throwable $e) {

                $mensagem = "Não foi possível editar. Verifique se já existe uma categoria com esse nome e tipo.";
                $tipoMensagem = "erro";

            }
        }
    }

    // ========== - Excluir Categoria - ========== \\

    elseif ($acao === "excluir") {

        $idCategoria = (int)($_POST["id_categoria"] ?? 0);

        if ($idCategoria <= 0) {

            $mensagem = "Categoria inválida.";
            $tipoMensagem = "erro";

        } else {

            try {

                $sql = "
                    DELETE FROM tb_categorias
                    WHERE cd_categoria = ?
                    AND id_usuario = ?
                ";

                $stmt = $conexao->prepare($sql);

                $stmt->bind_param(
                    "ii",
                    $idCategoria,
                    $idUsuario
                );

                $stmt->execute();

                $excluida = $stmt->affected_rows > 0;

                $stmt->close();

                if ($excluida) {
                    header("Location: categorias.php?sucesso=excluida");
                    exit;
                }

                $mensagem = "Categoria não encontrada.";
                $tipoMensagem = "erro";

            } catch (Throwable $e) {

                $mensagem = "Não foi possível excluir. Essa categoria pode estar vinculada a lançamentos.";
                $tipoMensagem = "erro";

            }
        }
    }
}

// ========== - Mensagens de Sucesso - ========== \\

if (isset($_GET["sucesso"])) {

    $sucessos = [
        "cadastrada" => "Categoria cadastrada com sucesso!",
        "editada" => "Categoria atualizada com sucesso!",
        "excluida" => "Categoria excluída com sucesso!"
    ];

    $chave = $_GET["sucesso"];

    if (isset($sucessos[$chave])) {
        $mensagem = $sucessos[$chave];
        $tipoMensagem = "sucesso";
    }
}

// ========== - Carregar Categorias  - ========== \\

$categorias = [];
$receitas = [];
$despesas = [];

$totalCategorias = 0;
$totalReceitas = 0;
$totalDespesas = 0;

$erroCategorias = false;

try {

    $sql = "
        SELECT
            cd_categoria,
            nm_categoria,
            ds_tipo,
            ds_cor
        FROM tb_categorias
        WHERE id_usuario = ?
        ORDER BY nm_categoria ASC
    ";

    $stmt = $conexao->prepare($sql);

    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();

    $resultado = $stmt->get_result();

    while ($categoria = $resultado->fetch_assoc()) {

        $cor = $categoria["ds_cor"] ?? "#168BFF";

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor)) {
            $cor = "#168BFF";
        }

        $categoria["ds_cor"] = $cor;

        $categorias[] = $categoria;

        if ($categoria["ds_tipo"] === "Receita") {
            $receitas[] = $categoria;
        } else {
            $despesas[] = $categoria;
        }
    }

    $stmt->close();

    $totalCategorias = count($categorias);
    $totalReceitas = count($receitas);
    $totalDespesas = count($despesas);

} catch (Throwable $e) {

    $erroCategorias = true;

}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Categorias | CashControl</title>

    <link rel="stylesheet" href="css/categorias.css">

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

            <a href="categorias.php" class="menu-item ativo">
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

            <a href="dashboard.php?sair=1" class="menu-item sair">
                <i class="bi bi-box-arrow-left"></i>
                <span>Sair da conta</span>
            </a>

        </div>

    </aside>

    <!-- ========== - Área Principal - ========== -->

    <main class="conteudo">

        <!-- BARRA SUPERIOR -->

        <header class="topbar">

            <div class="topbar-titulo">

                <strong>Categorias</strong>

                <span>
                    Organize suas receitas e despesas.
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
                    <span class="notificacao-ponto"></span>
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

                        <a href="dashboard.php?sair=1">
                            <i class="bi bi-box-arrow-left"></i>
                            Sair
                        </a>

                    </div>

                </div>

            </div>

        </header>

        <!-- ========== - Conteúdo Interno - ========== -->

        <div class="conteudo-interno">

            <!-- ========== - Saudação - ========== -->

            <section class="boas-vindas">

                <div>
                    <h1>Minhas categorias</h1>
                    <p>Organize seus lançamentos de forma simples.</p>
                </div>

                <button
                    type="button"
                    class="botao-adicionar"
                    onclick="abrirCadastro()"
                >
                    <i class="bi bi-plus-lg"></i>
                    Nova categoria
                </button>

            </section>

            <!-- ========== - Mensagem - ========== -->

            <?php if ($mensagem !== ""): ?>

                <div class="mensagem <?= escapar($tipoMensagem) ?>">

                    <i class="bi <?= $tipoMensagem === "sucesso" ? "bi-check-circle-fill" : "bi-exclamation-circle-fill" ?>"></i>

                    <span><?= escapar($mensagem) ?></span>

                    <button type="button" onclick="this.parentElement.remove()" aria-label="Fechar mensagem">
                        <i class="bi bi-x-lg"></i>
                    </button>

                </div>

            <?php endif; ?>

            <!-- ========== - Indicadores - ========== -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-tags-fill"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Total de categorias</span>
                        <strong><?= $erroCategorias ? "—" : $totalCategorias ?></strong>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-arrow-up"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Categorias de receita</span>
                        <strong><?= $erroCategorias ? "—" : $totalReceitas ?></strong>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone vermelho">
                        <i class="bi bi-arrow-down"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Categorias de despesa</span>
                        <strong><?= $erroCategorias ? "—" : $totalDespesas ?></strong>
                    </div>

                </article>

            </section>

            <!-- ========== - Painel de Categorias - ========== -->

            <section class="painel-principal">

                <!-- ========== - Receitas - ========== -->

                <article class="painel-card">

                    <div class="painel-cabecalho">

                        <h2>
                            <i class="bi bi-graph-up-arrow"></i>
                            Categorias de receita
                        </h2>

                        <span class="contador receita">
                            <?= $totalReceitas ?>
                        </span>

                    </div>

                    <?php if ($erroCategorias): ?>

                        <div class="lista-vazia">
                            <i class="bi bi-exclamation-circle"></i>
                            <strong>Não foi possível carregar as categorias.</strong>
                            <p>Verifique a conexão com o banco de dados.</p>
                        </div>

                    <?php elseif (empty($receitas)): ?>

                        <div class="lista-vazia">
                            <i class="bi bi-inbox"></i>
                            <strong>Nenhuma receita cadastrada</strong>
                            <p>Adicione uma categoria para organizar suas entradas.</p>
                        </div>

                    <?php else: ?>

                        <div class="lista-categorias">

                            <?php foreach ($receitas as $categoria): ?>

                                <div class="categoria-item">

                                    <div class="categoria-identificacao">

                                        <div
                                            class="categoria-icone"
                                            style="background-color: <?= escapar($categoria["ds_cor"]) ?>20; color: <?= escapar($categoria["ds_cor"]) ?>;"
                                        >
                                            <i class="bi bi-arrow-up-right"></i>
                                        </div>

                                        <div class="categoria-dados">
                                            <strong><?= escapar($categoria["nm_categoria"]) ?></strong>
                                            <span>Receita</span>
                                        </div>

                                    </div>

                                    <div class="categoria-acoes">

                                        <button
                                            type="button"
                                            class="acao editar"
                                            title="Editar categoria"
                                            onclick='abrirEdicao(
                                                <?= (int)$categoria["cd_categoria"] ?>,
                                                <?= json_encode($categoria["nm_categoria"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
                                                "Receita",
                                                "<?= escapar($categoria["ds_cor"]) ?>"
                                            )'
                                        >
                                            <i class="bi bi-pencil"></i>
                                        </button>

                                        <form method="POST" onsubmit="return confirmarExclusao()">

                                            <input type="hidden" name="acao" value="excluir">

                                            <input
                                                type="hidden"
                                                name="id_categoria"
                                                value="<?= (int)$categoria["cd_categoria"] ?>"
                                            >

                                            <button type="submit" class="acao excluir" title="Excluir categoria">
                                                <i class="bi bi-trash3"></i>
                                            </button>

                                        </form>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

                <!-- DESPESAS -->
                <!-- ========== - Despesas - ========== -->

                <article class="painel-card">

                    <div class="painel-cabecalho">

                        <h2>
                            <i class="bi bi-graph-down-arrow"></i>
                            Categorias de despesa
                        </h2>

                        <span class="contador despesa">
                            <?= $totalDespesas ?>
                        </span>

                    </div>

                    <?php if ($erroCategorias): ?>

                        <div class="lista-vazia">
                            <i class="bi bi-exclamation-circle"></i>
                            <strong>Não foi possível carregar as categorias.</strong>
                            <p>Verifique a conexão com o banco de dados.</p>
                        </div>

                    <?php elseif (empty($despesas)): ?>

                        <div class="lista-vazia">
                            <i class="bi bi-inbox"></i>
                            <strong>Nenhuma despesa cadastrada</strong>
                            <p>Adicione uma categoria para organizar suas saídas.</p>
                        </div>

                    <?php else: ?>

                        <div class="lista-categorias">

                            <?php foreach ($despesas as $categoria): ?>

                                <div class="categoria-item">

                                    <div class="categoria-identificacao">

                                        <div
                                            class="categoria-icone"
                                            style="background-color: <?= escapar($categoria["ds_cor"]) ?>20; color: <?= escapar($categoria["ds_cor"]) ?>;"
                                        >
                                            <i class="bi bi-arrow-down-left"></i>
                                        </div>

                                        <div class="categoria-dados">
                                            <strong><?= escapar($categoria["nm_categoria"]) ?></strong>
                                            <span>Despesa</span>
                                        </div>

                                    </div>

                                    <div class="categoria-acoes">

                                        <button
                                            type="button"
                                            class="acao editar"
                                            title="Editar categoria"
                                            onclick='abrirEdicao(
                                                <?= (int)$categoria["cd_categoria"] ?>,
                                                <?= json_encode($categoria["nm_categoria"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
                                                "Despesa",
                                                "<?= escapar($categoria["ds_cor"]) ?>"
                                            )'
                                        >
                                            <i class="bi bi-pencil"></i>
                                        </button>

                                        <form method="POST" onsubmit="return confirmarExclusao()">

                                            <input type="hidden" name="acao" value="excluir">

                                            <input
                                                type="hidden"
                                                name="id_categoria"
                                                value="<?= (int)$categoria["cd_categoria"] ?>"
                                            >

                                            <button type="submit" class="acao excluir" title="Excluir categoria">
                                                <i class="bi bi-trash3"></i>
                                            </button>

                                        </form>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

            </section>

            <!-- ========== - Informação - ========== -->

            <section class="painel-card informacao-card">

                <div class="informacao-icone">
                    <i class="bi bi-lightbulb"></i>
                </div>

                <div class="informacao-texto">

                    <strong>Uma dica para organizar suas finanças</strong>

                    <p>
                        Utilize categorias diferentes para identificar suas movimentações.
                        Assim, ficará mais fácil acompanhar para onde seu dinheiro está indo.
                    </p>

                </div>

            </section>

            <!-- RODAPÉ -->
            <!-- ========== - Rodapé - ========== -->

            <footer class="rodape">
                <span>© <?= date("Y") ?> CashControl - Todos os direitos reservados.</span>
            </footer>

        </div>

    </main>

</div>

<!-- ========== - Modal de Cadastro - ========== -->

<div class="modal-overlay" id="modalCadastro">

    <div class="modal-card">

        <div class="modal-cabecalho">

            <div>
                <h2>Nova categoria</h2>
                <p>Preencha as informações da categoria.</p>
            </div>

            <button type="button" class="modal-fechar" onclick="fecharCadastro()">
                <i class="bi bi-x-lg"></i>
            </button>

        </div>

        <form method="POST">

            <input type="hidden" name="acao" value="cadastrar">

            <div class="campo">

                <label for="nome">Nome da categoria</label>

                <input
                    type="text"
                    id="nome"
                    name="nome"
                    placeholder="Ex.: Alimentação"
                    maxlength="80"
                    required
                >

            </div>

            <div class="campo">

                <label for="tipo">Tipo da categoria</label>

                <select name="tipo" id="tipo" required>
                    <option value="Despesa">Despesa</option>
                    <option value="Receita">Receita</option>
                </select>

            </div>

            <div class="campo">

                <label for="cor">Cor da categoria</label>

                <div class="campo-cor">
                    <input type="color" name="cor" id="cor" value="#168BFF">
                    <span>Escolha uma cor para identificar a categoria.</span>
                </div>

            </div>

            <div class="modal-acoes">

                <button type="button" class="botao-cancelar" onclick="fecharCadastro()">
                    Cancelar
                </button>

                <button type="submit" class="botao-salvar">
                    <i class="bi bi-plus-lg"></i>
                    Cadastrar categoria
                </button>

            </div>

        </form>

    </div>

</div>

<!-- ========== - Modal de Edição - ========== -->

<div class="modal-overlay" id="modalEdicao">

    <div class="modal-card">

        <div class="modal-cabecalho">

            <div>
                <h2>Editar categoria</h2>
                <p>Atualize as informações da categoria.</p>
            </div>

            <button type="button" class="modal-fechar" onclick="fecharEdicao()">
                <i class="bi bi-x-lg"></i>
            </button>

        </div>

        <form method="POST">

            <input type="hidden" name="acao" value="editar">

            <input type="hidden" name="id_categoria" id="editar_id">

            <div class="campo">

                <label for="editar_nome">Nome da categoria</label>

                <input
                    type="text"
                    name="nome"
                    id="editar_nome"
                    maxlength="80"
                    required
                >

            </div>

            <div class="campo">

                <label for="editar_tipo">Tipo da categoria</label>

                <select name="tipo" id="editar_tipo" required>
                    <option value="Receita">Receita</option>
                    <option value="Despesa">Despesa</option>
                </select>

            </div>

            <div class="campo">

                <label for="editar_cor">Cor da categoria</label>

                <div class="campo-cor">
                    <input type="color" name="cor" id="editar_cor">
                    <span>Escolha uma cor para identificar a categoria.</span>
                </div>

            </div>

            <div class="modal-acoes">

                <button type="button" class="botao-cancelar" onclick="fecharEdicao()">
                    Cancelar
                </button>

                <button type="submit" class="botao-salvar">
                    <i class="bi bi-check-lg"></i>
                    Salvar alterações
                </button>

            </div>

        </form>

    </div>

</div>

<script>

// ========== - Modal de Cadastro - ========== \\

function abrirCadastro() {

    document.getElementById("modalCadastro").classList.add("ativo");

    setTimeout(() => {
        document.getElementById("nome").focus();
    }, 100);

}

function fecharCadastro() {

    document.getElementById("modalCadastro").classList.remove("ativo");

}

// ========== - Modal de Edição - ========== \\

function abrirEdicao(id, nome, tipo, cor) {

    document.getElementById("editar_id").value = id;
    document.getElementById("editar_nome").value = nome;
    document.getElementById("editar_tipo").value = tipo;
    document.getElementById("editar_cor").value = cor;

    document.getElementById("modalEdicao").classList.add("ativo");

}

function fecharEdicao() {

    document.getElementById("modalEdicao").classList.remove("ativo");

}

// ========== - Fechar Modais ao Clicar Fora - ========== \\

document.querySelectorAll(".modal-overlay").forEach(modal => {

    modal.addEventListener("click", function(event) {

        if (event.target === this) {
            this.classList.remove("ativo");
        }

    });

});

// ========== - Confirmar Exclusão - ========== \\

function confirmarExclusao() {

    return confirm("Deseja realmente excluir esta categoria?");

}

// ========== - Fechar Modal com ESC - ========== \\

document.addEventListener("keydown", function(event) {

    if (event.key === "Escape") {
        fecharCadastro();
        fecharEdicao();
    }

});

</script>

</body>
</html>