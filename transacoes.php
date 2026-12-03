
<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

// =====================================================
// CASHCONTROL - TRANSAÇÕES
// =====================================================

if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

$idUsuario = (int) $_SESSION["usuario_id"];
$loginUsuario = $_SESSION["usuario_login"] ?? "usuario";

// =====================================================
// FUNÇÕES
// =====================================================

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function formatarMoeda($valor) {
    return "R$ " . number_format((float)$valor, 2, ",", ".");
}

function executarConsulta($conexao, $sql, $tipos = "", $parametros = []) {
    $stmt = $conexao->prepare($sql);

    if (!$stmt) {
        throw new Exception("Não foi possível preparar a consulta.");
    }

    if ($tipos !== "" && !empty($parametros)) {
        $referencias = [];

        foreach ($parametros as $indice => $valor) {
            $referencias[$indice] = &$parametros[$indice];
        }

        array_unshift($referencias, $tipos);
        call_user_func_array([$stmt, "bind_param"], $referencias);
    }

    $stmt->execute();

    return $stmt;
}

// =====================================================
// MENSAGENS
// =====================================================

$mensagem = "";
$tipoMensagem = "";

if (isset($_SESSION["mensagem_transacao"])) {
    $mensagem = $_SESSION["mensagem_transacao"]["texto"];
    $tipoMensagem = $_SESSION["mensagem_transacao"]["tipo"];

    unset($_SESSION["mensagem_transacao"]);
}

// =====================================================
// CADASTRAR / EDITAR / EXCLUIR
// =====================================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $acao = $_POST["acao"] ?? "";

    try {

        // CADASTRAR OU EDITAR
        if ($acao === "salvar") {

            $idLancamento = (int)($_POST["id_lancamento"] ?? 0);
            $descricao = trim($_POST["descricao"] ?? "");
            $valor = (float)str_replace(",", ".", $_POST["valor"] ?? "0");
            $tipo = $_POST["tipo"] ?? "";
            $data = $_POST["data"] ?? "";
            $idConta = (int)($_POST["id_conta"] ?? 0);
            $idCategoria = !empty($_POST["id_categoria"])
                ? (int)$_POST["id_categoria"]
                : null;
            $idFormaPagamento = !empty($_POST["id_forma_pagamento"])
                ? (int)$_POST["id_forma_pagamento"]
                : null;
            $status = $_POST["status"] ?? "Confirmado";
            $observacao = trim($_POST["observacao"] ?? "");

            if (
                $descricao === "" ||
                $valor <= 0 ||
                !in_array($tipo, ["Receita", "Despesa"], true) ||
                $data === "" ||
                $idConta <= 0 ||
                !in_array($status, ["Confirmado", "Pendente", "Cancelado"], true)
            ) {
                throw new Exception("Preencha corretamente os campos obrigatórios.");
            }

            // Verificar se a conta pertence ao usuário
            $stmtConta = executarConsulta(
                $conexao,
                "SELECT cd_conta FROM tb_contas WHERE cd_conta = ? AND id_usuario = ?",
                "ii",
                [$idConta, $idUsuario]
            );

            $contaExiste = $stmtConta->get_result()->num_rows > 0;
            $stmtConta->close();

            if (!$contaExiste) {
                throw new Exception("A conta selecionada não é válida.");
            }

            // Verificar categoria
            if ($idCategoria !== null) {

                $stmtCategoria = executarConsulta(
                    $conexao,
                    "SELECT cd_categoria FROM tb_categorias WHERE cd_categoria = ? AND id_usuario = ?",
                    "ii",
                    [$idCategoria, $idUsuario]
                );

                $categoriaExiste = $stmtCategoria->get_result()->num_rows > 0;
                $stmtCategoria->close();

                if (!$categoriaExiste) {
                    throw new Exception("A categoria selecionada não é válida.");
                }
            }

            if ($idLancamento > 0) {

                $sql = "
                    UPDATE tb_lancamentos
                    SET
                        id_conta = ?,
                        id_categoria = ?,
                        id_forma_pagamento = ?,
                        ds_descricao = ?,
                        vl_lancamento = ?,
                        ds_tipo = ?,
                        dt_lancamento = ?,
                        ds_observacao = ?,
                        ds_status = ?
                    WHERE cd_lancamento = ?
                    AND id_usuario = ?
                ";

                $stmt = executarConsulta(
                    $conexao,
                    $sql,
                    "iiisdssssii",
                    [
                        $idConta,
                        $idCategoria,
                        $idFormaPagamento,
                        $descricao,
                        $valor,
                        $tipo,
                        $data,
                        $observacao,
                        $status,
                        $idLancamento,
                        $idUsuario
                    ]
                );

                $stmt->close();

                $_SESSION["mensagem_transacao"] = [
                    "texto" => "Transação atualizada com sucesso!",
                    "tipo" => "sucesso"
                ];

            } else {

                $sql = "
                    INSERT INTO tb_lancamentos (
                        id_usuario,
                        id_conta,
                        id_categoria,
                        id_forma_pagamento,
                        ds_descricao,
                        vl_lancamento,
                        ds_tipo,
                        dt_lancamento,
                        ds_observacao,
                        ds_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ";

                $stmt = executarConsulta(
                    $conexao,
                    $sql,
                    "iiiisdssss",
                    [
                        $idUsuario,
                        $idConta,
                        $idCategoria,
                        $idFormaPagamento,
                        $descricao,
                        $valor,
                        $tipo,
                        $data,
                        $observacao,
                        $status
                    ]
                );

                $stmt->close();

                $_SESSION["mensagem_transacao"] = [
                    "texto" => "Transação cadastrada com sucesso!",
                    "tipo" => "sucesso"
                ];
            }

        // EXCLUIR
        } elseif ($acao === "excluir") {

            $idLancamento = (int)($_POST["id_lancamento"] ?? 0);

            if ($idLancamento <= 0) {
                throw new Exception("Transação inválida.");
            }

            $stmt = executarConsulta(
                $conexao,
                "DELETE FROM tb_lancamentos WHERE cd_lancamento = ? AND id_usuario = ?",
                "ii",
                [$idLancamento, $idUsuario]
            );

            $stmt->close();

            $_SESSION["mensagem_transacao"] = [
                "texto" => "Transação excluída com sucesso!",
                "tipo" => "sucesso"
            ];

        }

    } catch (Throwable $e) {

        $_SESSION["mensagem_transacao"] = [
            "texto" => $e->getMessage(),
            "tipo" => "erro"
        ];
    }

    header("Location: transacoes.php");
    exit;
}

// =====================================================
// CARREGAR CONTAS
// =====================================================

$contas = [];

try {

    $stmt = executarConsulta(
        $conexao,
        "
            SELECT cd_conta, nm_conta
            FROM tb_contas
            WHERE id_usuario = ?
            ORDER BY nm_conta ASC
        ",
        "i",
        [$idUsuario]
    );

    $resultado = $stmt->get_result();

    while ($linha = $resultado->fetch_assoc()) {
        $contas[] = $linha;
    }

    $stmt->close();

} catch (Throwable $e) {
    $contas = [];
}

// =====================================================
// CARREGAR CATEGORIAS
// =====================================================

$categorias = [];

try {

    $stmt = executarConsulta(
        $conexao,
        "
            SELECT cd_categoria, nm_categoria, ds_tipo
            FROM tb_categorias
            WHERE id_usuario = ?
            ORDER BY nm_categoria ASC
        ",
        "i",
        [$idUsuario]
    );

    $resultado = $stmt->get_result();

    while ($linha = $resultado->fetch_assoc()) {
        $categorias[] = $linha;
    }

    $stmt->close();

} catch (Throwable $e) {
    $categorias = [];
}

// =====================================================
// CARREGAR FORMAS DE PAGAMENTO
// =====================================================

$formasPagamento = [];

try {

    $resultado = $conexao->query("
        SELECT cd_forma_pagamento, nm_forma_pagamento
        FROM tb_formas_pagamento
        ORDER BY nm_forma_pagamento ASC
    ");

    while ($linha = $resultado->fetch_assoc()) {
        $formasPagamento[] = $linha;
    }

} catch (Throwable $e) {
    $formasPagamento = [];
}

// =====================================================
// FILTROS
// =====================================================

$filtroTipo = $_GET["tipo"] ?? "";
$filtroStatus = $_GET["status"] ?? "";
$filtroPesquisa = trim($_GET["pesquisa"] ?? "");
$filtroDataInicio = $_GET["data_inicio"] ?? "";
$filtroDataFim = $_GET["data_fim"] ?? "";

$where = ["l.id_usuario = ?"];
$tipos = "i";
$parametros = [$idUsuario];

if (in_array($filtroTipo, ["Receita", "Despesa"], true)) {
    $where[] = "l.ds_tipo = ?";
    $tipos .= "s";
    $parametros[] = $filtroTipo;
}

if (in_array($filtroStatus, ["Confirmado", "Pendente", "Cancelado"], true)) {
    $where[] = "l.ds_status = ?";
    $tipos .= "s";
    $parametros[] = $filtroStatus;
}

if ($filtroPesquisa !== "") {
    $where[] = "l.ds_descricao LIKE ?";
    $tipos .= "s";
    $parametros[] = "%" . $filtroPesquisa . "%";
}

if ($filtroDataInicio !== "") {
    $where[] = "l.dt_lancamento >= ?";
    $tipos .= "s";
    $parametros[] = $filtroDataInicio;
}

if ($filtroDataFim !== "") {
    $where[] = "l.dt_lancamento <= ?";
    $tipos .= "s";
    $parametros[] = $filtroDataFim;
}

$whereSql = implode(" AND ", $where);

// =====================================================
// BUSCAR TRANSAÇÕES
// =====================================================

$transacoes = [];
$totalReceitas = 0;
$totalDespesas = 0;
$saldoPeriodo = 0;
$erroTransacoes = false;

try {

    $sql = "
        SELECT
            l.cd_lancamento,
            l.ds_descricao,
            l.vl_lancamento,
            l.ds_tipo,
            l.dt_lancamento,
            l.ds_status,
            l.ds_observacao,
            c.nm_conta,
            cat.nm_categoria,
            fp.nm_forma_pagamento
        FROM tb_lancamentos l
        LEFT JOIN tb_contas c
            ON c.cd_conta = l.id_conta
        LEFT JOIN tb_categorias cat
            ON cat.cd_categoria = l.id_categoria
        LEFT JOIN tb_formas_pagamento fp
            ON fp.cd_forma_pagamento = l.id_forma_pagamento
        WHERE $whereSql
        ORDER BY l.dt_lancamento DESC, l.cd_lancamento DESC
    ";

    $stmt = executarConsulta(
        $conexao,
        $sql,
        $tipos,
        $parametros
    );

    $resultado = $stmt->get_result();

    while ($linha = $resultado->fetch_assoc()) {

        $transacoes[] = $linha;

        if ($linha["ds_status"] !== "Cancelado") {

            if ($linha["ds_tipo"] === "Receita") {
                $totalReceitas += (float)$linha["vl_lancamento"];
            } elseif ($linha["ds_tipo"] === "Despesa") {
                $totalDespesas += (float)$linha["vl_lancamento"];
            }
        }
    }

    $stmt->close();

    $saldoPeriodo = $totalReceitas - $totalDespesas;

} catch (Throwable $e) {
    $erroTransacoes = true;
}

// =====================================================
// DATA ATUAL PARA O FORMULÁRIO
// =====================================================

$dataAtual = date("Y-m-d");

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Transações | CashControl</title>

    <link rel="stylesheet" href="css/transacoes.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

</head>

<body>

<div class="layout">

    <!-- MENU LATERAL -->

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

            <a href="transacoes.php" class="menu-item ativo">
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

    <!-- ÁREA PRINCIPAL -->

    <main class="conteudo">

        <!-- BARRA SUPERIOR -->

        <header class="topbar">

            <div class="topbar-titulo">
                <strong>Transações</strong>
                <span>Gerencie suas receitas e despesas.</span>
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

                        <a href="#" class="indisponivel">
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

        <div class="conteudo-interno">

            <!-- CABEÇALHO DA PÁGINA -->

            <section class="pagina-cabecalho">

                <div>
                    <h1>Minhas transações</h1>
                    <p>Acompanhe e organize suas movimentações financeiras.</p>
                </div>

                <button type="button" class="botao-adicionar" onclick="abrirModal()">
                    <i class="bi bi-plus-lg"></i>
                    Nova transação
                </button>

            </section>

            <!-- MENSAGEM -->

            <?php if ($mensagem !== ""): ?>

                <div class="mensagem <?= escapar($tipoMensagem) ?>">
                    <i class="bi <?= $tipoMensagem === "sucesso" ? "bi-check-circle-fill" : "bi-exclamation-circle-fill" ?>"></i>
                    <?= escapar($mensagem) ?>
                </div>

            <?php endif; ?>

            <!-- INDICADORES -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-arrow-left-right"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Saldo do período</span>
                        <strong><?= formatarMoeda($saldoPeriodo) ?></strong>
                        <small>Receitas menos despesas</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-arrow-up"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Total de receitas</span>
                        <strong class="valor-receita"><?= formatarMoeda($totalReceitas) ?></strong>
                        <small>Transações não canceladas</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone vermelho">
                        <i class="bi bi-arrow-down"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Total de despesas</span>
                        <strong class="valor-despesa"><?= formatarMoeda($totalDespesas) ?></strong>
                        <small>Transações não canceladas</small>
                    </div>

                </article>

            </section>

            <!-- FILTROS -->

            <section class="painel-card filtros-card">

                <div class="painel-cabecalho">
                    <h2>
                        <i class="bi bi-funnel"></i>
                        Filtrar transações
                    </h2>
                </div>

                <form method="GET" class="form-filtros">

                    <div class="campo-filtro campo-pesquisa">
                        <label for="pesquisa">Pesquisar</label>

                        <div class="input-com-icone">
                            <i class="bi bi-search"></i>
                            <input
                                type="text"
                                id="pesquisa"
                                name="pesquisa"
                                placeholder="Buscar descrição..."
                                value="<?= escapar($filtroPesquisa) ?>"
                            >
                        </div>
                    </div>

                    <div class="campo-filtro">
                        <label for="tipo">Tipo</label>

                        <select name="tipo" id="tipo">
                            <option value="">Todos</option>
                            <option value="Receita" <?= $filtroTipo === "Receita" ? "selected" : "" ?>>Receitas</option>
                            <option value="Despesa" <?= $filtroTipo === "Despesa" ? "selected" : "" ?>>Despesas</option>
                        </select>
                    </div>

                    <div class="campo-filtro">
                        <label for="status">Status</label>

                        <select name="status" id="status">
                            <option value="">Todos</option>
                            <option value="Confirmado" <?= $filtroStatus === "Confirmado" ? "selected" : "" ?>>Confirmado</option>
                            <option value="Pendente" <?= $filtroStatus === "Pendente" ? "selected" : "" ?>>Pendente</option>
                            <option value="Cancelado" <?= $filtroStatus === "Cancelado" ? "selected" : "" ?>>Cancelado</option>
                        </select>
                    </div>

                    <div class="campo-filtro">
                        <label for="data_inicio">De</label>
                        <input
                            type="date"
                            name="data_inicio"
                            id="data_inicio"
                            value="<?= escapar($filtroDataInicio) ?>"
                        >
                    </div>

                    <div class="campo-filtro">
                        <label for="data_fim">Até</label>
                        <input
                            type="date"
                            name="data_fim"
                            id="data_fim"
                            value="<?= escapar($filtroDataFim) ?>"
                        >
                    </div>

                    <div class="acoes-filtro">

                        <button type="submit" class="botao-filtrar">
                            <i class="bi bi-search"></i>
                            Filtrar
                        </button>

                        <a href="transacoes.php" class="botao-limpar">
                            Limpar
                        </a>

                    </div>

                </form>

            </section>

            <!-- LISTAGEM -->

            <section class="painel-card transacoes-card">

                <div class="painel-cabecalho">

                    <div>
                        <h2>
                            <i class="bi bi-list-ul"></i>
                            Histórico de transações
                        </h2>

                        <p class="subtitulo-painel">
                            <?= count($transacoes) ?> <?= count($transacoes) === 1 ? "transação encontrada" : "transações encontradas" ?>
                        </p>
                    </div>

                </div>

                <?php if ($erroTransacoes): ?>

                    <div class="lista-vazia">
                        <i class="bi bi-exclamation-circle"></i>
                        <strong>Não foi possível carregar as transações.</strong>
                        <p>Verifique a estrutura das tabelas e a conexão com o banco de dados.</p>
                    </div>

                <?php elseif (empty($transacoes)): ?>

                    <div class="lista-vazia">
                        <i class="bi bi-receipt"></i>
                        <strong>Nenhuma transação encontrada</strong>
                        <p>Cadastre uma nova receita ou despesa para começar.</p>

                        <button type="button" class="botao-vazio" onclick="abrirModal()">
                            <i class="bi bi-plus-lg"></i>
                            Adicionar transação
                        </button>
                    </div>

                <?php else: ?>

                    <div class="tabela-container">

                        <table class="tabela-transacoes">

                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th>Categoria</th>
                                    <th>Conta</th>
                                    <th>Data</th>
                                    <th>Status</th>
                                    <th>Valor</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($transacoes as $transacao): ?>

                                    <?php
                                        $ehReceita = $transacao["ds_tipo"] === "Receita";

                                        $dadosEdicao = [
                                            "id" => (int)$transacao["cd_lancamento"],
                                            "descricao" => $transacao["ds_descricao"],
                                            "valor" => $transacao["vl_lancamento"],
                                            "tipo" => $transacao["ds_tipo"],
                                            "data" => $transacao["dt_lancamento"],
                                            "status" => $transacao["ds_status"],
                                            "observacao" => $transacao["ds_observacao"] ?? ""
                                        ];
                                    ?>

                                    <tr>

                                        <td>
                                            <div class="descricao-transacao">
                                                <div class="transacao-icone <?= $ehReceita ? "receita" : "despesa" ?>">
                                                    <i class="bi <?= $ehReceita ? "bi-arrow-down-left" : "bi-arrow-up-right" ?>"></i>
                                                </div>

                                                <div>
                                                    <strong><?= escapar($transacao["ds_descricao"]) ?></strong>
                                                    <span><?= escapar($transacao["nm_forma_pagamento"] ?? "Não informado") ?></span>
                                                </div>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="texto-tabela">
                                                <?= escapar($transacao["nm_categoria"] ?? "Sem categoria") ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="texto-tabela">
                                                <?= escapar($transacao["nm_conta"] ?? "Sem conta") ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="texto-tabela">
                                                <?= date("d/m/Y", strtotime($transacao["dt_lancamento"])) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="status <?= strtolower($transacao["ds_status"]) ?>">
                                                <?= escapar($transacao["ds_status"]) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <strong class="valor-tabela <?= $ehReceita ? "receita" : "despesa" ?>">
                                                <?= $ehReceita ? "+" : "−" ?>
                                                <?= formatarMoeda($transacao["vl_lancamento"]) ?>
                                            </strong>
                                        </td>

                                        <td>

                                            <div class="acoes-tabela">

                                                <button
                                                    type="button"
                                                    class="acao editar"
                                                    title="Editar"
                                                    onclick='editarTransacao(
                                                        <?= (int)$transacao["cd_lancamento"] ?>,
                                                        <?= json_encode($transacao["ds_descricao"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
                                                        <?= json_encode($transacao["vl_lancamento"]) ?>,
                                                        <?= json_encode($transacao["ds_tipo"]) ?>,
                                                        <?= json_encode($transacao["dt_lancamento"]) ?>,
                                                        <?= json_encode($transacao["ds_status"]) ?>,
                                                        <?= json_encode($transacao["ds_observacao"] ?? "", JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
                                                        <?= json_encode($transacao["nm_conta"] ?? "") ?>
                                                    )'
                                                >
                                                    <i class="bi bi-pencil"></i>
                                                </button>

                                                <form method="POST" onsubmit="return confirm('Deseja realmente excluir esta transação?')">
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="id_lancamento" value="<?= (int)$transacao["cd_lancamento"] ?>">

                                                    <button type="submit" class="acao excluir" title="Excluir">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

            <!-- RODAPÉ -->

            <footer class="rodape">
                <span>© <?= date("Y") ?> CashControl - Todos os direitos reservados.</span>
            </footer>

        </div>

    </main>

</div>

<!-- =====================================================
     MODAL DE TRANSAÇÃO
===================================================== -->

<div class="modal-overlay" id="modalTransacao">

    <div class="modal-conteudo">

        <div class="modal-cabecalho">

            <div>
                <h2 id="tituloModal">Nova transação</h2>
                <p>Preencha os dados da movimentação.</p>
            </div>

            <button type="button" class="botao-fechar" onclick="fecharModal()">
                <i class="bi bi-x-lg"></i>
            </button>

        </div>

        <form method="POST" class="form-transacao" id="formTransacao">

            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id_lancamento" id="id_lancamento" value="">

            <div class="campo-form">
                <label for="descricao">Descrição *</label>
                <input
                    type="text"
                    name="descricao"
                    id="descricao"
                    placeholder="Ex.: Compra no mercado"
                    maxlength="150"
                    required
                >
            </div>

            <div class="linha-form">

                <div class="campo-form">
                    <label for="valor">Valor *</label>
                    <input
                        type="number"
                        name="valor"
                        id="valor"
                        placeholder="0,00"
                        min="0.01"
                        step="0.01"
                        required
                    >
                </div>

                <div class="campo-form">
                    <label for="tipoTransacao">Tipo *</label>
                    <select name="tipo" id="tipoTransacao" required>
                        <option value="Despesa">Despesa</option>
                        <option value="Receita">Receita</option>
                    </select>
                </div>

            </div>

            <div class="linha-form">

                <div class="campo-form">
                    <label for="data">Data *</label>
                    <input
                        type="date"
                        name="data"
                        id="data"
                        value="<?= escapar($dataAtual) ?>"
                        required
                    >
                </div>

                <div class="campo-form">
                    <label for="statusTransacao">Status *</label>
                    <select name="status" id="statusTransacao" required>
                        <option value="Confirmado">Confirmado</option>
                        <option value="Pendente">Pendente</option>
                        <option value="Cancelado">Cancelado</option>
                    </select>
                </div>

            </div>

            <div class="campo-form">
                <label for="id_conta">Conta financeira *</label>

                <select name="id_conta" id="id_conta" required>
                    <option value="">Selecione uma conta</option>

                    <?php foreach ($contas as $conta): ?>
                        <option value="<?= (int)$conta["cd_conta"] ?>">
                            <?= escapar($conta["nm_conta"]) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="linha-form">

                <div class="campo-form">
                    <label for="id_categoria">Categoria</label>

                    <select name="id_categoria" id="id_categoria">
                        <option value="">Sem categoria</option>

                        <?php foreach ($categorias as $categoria): ?>
                            <option
                                value="<?= (int)$categoria["cd_categoria"] ?>"
                                data-tipo="<?= escapar($categoria["ds_tipo"]) ?>"
                            >
                                <?= escapar($categoria["nm_categoria"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="campo-form">
                    <label for="id_forma_pagamento">Forma de pagamento</label>

                    <select name="id_forma_pagamento" id="id_forma_pagamento">
                        <option value="">Não informado</option>

                        <?php foreach ($formasPagamento as $forma): ?>
                            <option value="<?= (int)$forma["cd_forma_pagamento"] ?>">
                                <?= escapar($forma["nm_forma_pagamento"]) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

            </div>

            <div class="campo-form">
                <label for="observacao">Observação</label>
                <textarea
                    name="observacao"
                    id="observacao"
                    rows="3"
                    placeholder="Adicione alguma informação (opcional)..."
                ></textarea>
            </div>

            <div class="modal-acoes">

                <button type="button" class="botao-cancelar" onclick="fecharModal()">
                    Cancelar
                </button>

                <button type="submit" class="botao-salvar">
                    <i class="bi bi-check-lg"></i>
                    Salvar transação
                </button>

            </div>

        </form>

    </div>

</div>

<script>

// =====================================================
// MODAL
// =====================================================

const modal = document.getElementById("modalTransacao");

function abrirModal() {

    document.getElementById("formTransacao").reset();

    document.getElementById("id_lancamento").value = "";
    document.getElementById("tituloModal").textContent = "Nova transação";

    document.getElementById("data").value = "<?= escapar($dataAtual) ?>";
    document.getElementById("tipoTransacao").value = "Despesa";
    document.getElementById("statusTransacao").value = "Confirmado";

    atualizarCategorias();

    modal.classList.add("ativo");
    document.body.classList.add("modal-aberto");

}

function fecharModal() {
    modal.classList.remove("ativo");
    document.body.classList.remove("modal-aberto");
}

// =====================================================
// EDITAR TRANSAÇÃO
// =====================================================

function editarTransacao(
    id,
    descricao,
    valor,
    tipo,
    data,
    status,
    observacao,
    nomeConta
) {

    document.getElementById("id_lancamento").value = id;
    document.getElementById("descricao").value = descricao;
    document.getElementById("valor").value = valor;
    document.getElementById("tipoTransacao").value = tipo;
    document.getElementById("data").value = data;
    document.getElementById("statusTransacao").value = status;
    document.getElementById("observacao").value = observacao;

    // Selecionar a conta pelo nome associado à transação
    const selectConta = document.getElementById("id_conta");

    for (let i = 0; i < selectConta.options.length; i++) {
        if (selectConta.options[i].text === nomeConta) {
            selectConta.selectedIndex = i;
            break;
        }
    }

    document.getElementById("tituloModal").textContent = "Editar transação";

    atualizarCategorias();

    modal.classList.add("ativo");
    document.body.classList.add("modal-aberto");

}

// =====================================================
// FILTRAR CATEGORIAS PELO TIPO
// =====================================================

function atualizarCategorias() {

    const tipo = document.getElementById("tipoTransacao").value;
    const categoria = document.getElementById("id_categoria");

    for (const opcao of categoria.options) {

        if (opcao.value === "") {
            opcao.hidden = false;
            continue;
        }

        const tipoCategoria = opcao.dataset.tipo;

        opcao.hidden = tipoCategoria !== tipo;
    }

    if (
        categoria.selectedOptions.length > 0 &&
        categoria.selectedOptions[0].hidden
    ) {
        categoria.value = "";
    }

}

document.getElementById("tipoTransacao").addEventListener("change", atualizarCategorias);

// =====================================================
// FECHAR MODAL
// =====================================================

modal.addEventListener("click", function(event) {
    if (event.target === modal) {
        fecharModal();
    }
});

document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        fecharModal();
    }
});

</script>

</body>
</html>