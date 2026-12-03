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

function formatarMoeda($valor) {
    return "R$ " . number_format((float)$valor, 2, ",", ".");
}

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

// ========== - Período Selecionado - ========== \\

$mesAtual = (int) date("m");
$anoAtual = (int) date("Y");

$mes = isset($_GET["mes"]) ? (int) $_GET["mes"] : $mesAtual;
$ano = isset($_GET["ano"]) ? (int) $_GET["ano"] : $anoAtual;

if ($mes < 1 || $mes > 12) {
    $mes = $mesAtual;
}

if ($ano < 2020 || $ano > 2100) {
    $ano = $anoAtual;
}

$nomesMeses = [
    1 => "Janeiro",
    2 => "Fevereiro",
    3 => "Março",
    4 => "Abril",
    5 => "Maio",
    6 => "Junho",
    7 => "Julho",
    8 => "Agosto",
    9 => "Setembro",
    10 => "Outubro",
    11 => "Novembro",
    12 => "Dezembro"
];

$inicioPeriodo = sprintf("%04d-%02d-01", $ano, $mes);
$fimPeriodo = date("Y-m-d", strtotime($inicioPeriodo . " +1 month"));

// ========== - Mensagens - ========== \\

$mensagem = "";
$tipoMensagem = "";

// ========== - Cadastrar Orçamento - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cadastrar_orcamento"])) {

    $idCategoria = (int) ($_POST["id_categoria"] ?? 0);
    $limite = str_replace(",", ".", trim($_POST["limite"] ?? ""));

    $mesCadastro = (int) ($_POST["mes"] ?? $mes);
    $anoCadastro = (int) ($_POST["ano"] ?? $ano);

    if (
        $idCategoria <= 0 ||
        !is_numeric($limite) ||
        (float)$limite <= 0 ||
        $mesCadastro < 1 ||
        $mesCadastro > 12 ||
        $anoCadastro < 2020 ||
        $anoCadastro > 2100
    ) {

        $mensagem = "Preencha os dados do orçamento corretamente.";
        $tipoMensagem = "erro";

    } else {

        try {

            // ========== - Verificar se a Categoria Pertence ao Usuário - ========== \\

            $sqlCategoria = "
                SELECT cd_categoria
                FROM tb_categorias
                WHERE cd_categoria = ?
                AND id_usuario = ?
                AND ds_tipo = 'Despesa'
                LIMIT 1
            ";

            $stmtCategoria = $conexao->prepare($sqlCategoria);
            $stmtCategoria->bind_param("ii", $idCategoria, $idUsuario);
            $stmtCategoria->execute();

            $categoriaValida = $stmtCategoria->get_result()->num_rows > 0;

            $stmtCategoria->close();

            if (!$categoriaValida) {

                $mensagem = "Categoria inválida.";
                $tipoMensagem = "erro";

            } else {

                // ========== - Verificar Orçamento Duplicado - ========== \\

                $sqlVerificar = "
                    SELECT cd_orcamento
                    FROM tb_orcamentos
                    WHERE id_usuario = ?
                    AND id_categoria = ?
                    AND nr_mes = ?
                    AND nr_ano = ?
                    LIMIT 1
                ";

                $stmtVerificar = $conexao->prepare($sqlVerificar);
                $stmtVerificar->bind_param(
                    "iiii",
                    $idUsuario,
                    $idCategoria,
                    $mesCadastro,
                    $anoCadastro
                );

                $stmtVerificar->execute();

                $duplicado = $stmtVerificar->get_result()->num_rows > 0;

                $stmtVerificar->close();

                if ($duplicado) {

                    $mensagem = "Já existe um orçamento para essa categoria neste período.";
                    $tipoMensagem = "erro";

                } else {

                    // ========== - Inserir Orçamento - ========== \\

                    $sqlInserir = "
                        INSERT INTO tb_orcamentos (
                            id_usuario,
                            id_categoria,
                            vl_limite,
                            nr_mes,
                            nr_ano
                        )
                        VALUES (?, ?, ?, ?, ?)
                    ";

                    $stmtInserir = $conexao->prepare($sqlInserir);

                    $limite = (float) $limite;

                    $stmtInserir->bind_param(
                        "iidii",
                        $idUsuario,
                        $idCategoria,
                        $limite,
                        $mesCadastro,
                        $anoCadastro
                    );

                    $stmtInserir->execute();
                    $stmtInserir->close();

                    header("Location: orcamento.php?mes=" . $mesCadastro . "&ano=" . $anoCadastro . "&sucesso=cadastrado");
                    exit;
                }
            }

        } catch (Throwable $e) {

            $mensagem = "Não foi possível cadastrar o orçamento.";
            $tipoMensagem = "erro";

        }
    }
}

// ========== - Excluir Orçamento - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["excluir_orcamento"])) {

    $idOrcamento = (int) ($_POST["id_orcamento"] ?? 0);

    try {

        $sqlExcluir = "
            DELETE FROM tb_orcamentos
            WHERE cd_orcamento = ?
            AND id_usuario = ?
        ";

        $stmtExcluir = $conexao->prepare($sqlExcluir);
        $stmtExcluir->bind_param("ii", $idOrcamento, $idUsuario);
        $stmtExcluir->execute();

        $stmtExcluir->close();

        header("Location: orcamento.php?mes=" . $mes . "&ano=" . $ano . "&sucesso=excluido");
        exit;

    } catch (Throwable $e) {

        $mensagem = "Não foi possível excluir o orçamento.";
        $tipoMensagem = "erro";

    }
}

// ========== - Mensagens de Sucesso - ========== \\

if (isset($_GET["sucesso"])) {

    if ($_GET["sucesso"] === "cadastrado") {
        $mensagem = "Orçamento cadastrado com sucesso!";
        $tipoMensagem = "sucesso";
    }

    if ($_GET["sucesso"] === "excluido") {
        $mensagem = "Orçamento excluído com sucesso!";
        $tipoMensagem = "sucesso";
    }
}

// ========== - Carregar Categorias de Despesa - ========== \\

$categorias = [];
$erroCategorias = false;

try {

    $sqlCategorias = "
        SELECT
            cd_categoria,
            nm_categoria,
            ds_icone,
            ds_cor
        FROM tb_categorias
        WHERE id_usuario = ?
        AND ds_tipo = 'Despesa'
        ORDER BY nm_categoria ASC
    ";

    $stmtCategorias = $conexao->prepare($sqlCategorias);
    $stmtCategorias->bind_param("i", $idUsuario);
    $stmtCategorias->execute();

    $resultadoCategorias = $stmtCategorias->get_result();

    while ($categoria = $resultadoCategorias->fetch_assoc()) {
        $categorias[] = $categoria;
    }

    $stmtCategorias->close();

} catch (Throwable $e) {
    $erroCategorias = true;
}

// ========== - Carregar Orçamento e Gastos - ========== \\

$orcamentos = [];

$totalLimites = 0;
$totalGastos = 0;
$totalDisponivel = 0;
$totalOrcamentos = 0;

$erroOrcamentos = false;

try {

    $sqlOrcamentos = "
        SELECT
            o.cd_orcamento,
            o.id_categoria,
            o.vl_limite,
            o.nr_mes,
            o.nr_ano,

            c.nm_categoria,
            c.ds_icone,
            c.ds_cor,

            COALESCE(SUM(l.vl_lancamento), 0) AS total_gasto

        FROM tb_orcamentos o

        INNER JOIN tb_categorias c
            ON c.cd_categoria = o.id_categoria

        LEFT JOIN tb_lancamentos l
            ON l.id_categoria = o.id_categoria
            AND l.id_usuario = o.id_usuario
            AND l.ds_tipo = 'Despesa'
            AND l.ds_status = 'Confirmado'
            AND l.dt_lancamento >= ?
            AND l.dt_lancamento < ?

        WHERE o.id_usuario = ?
        AND o.nr_mes = ?
        AND o.nr_ano = ?

        GROUP BY
            o.cd_orcamento,
            o.id_categoria,
            o.vl_limite,
            o.nr_mes,
            o.nr_ano,
            c.nm_categoria,
            c.ds_icone,
            c.ds_cor

        ORDER BY c.nm_categoria ASC
    ";

    $stmtOrcamentos = $conexao->prepare($sqlOrcamentos);

    $stmtOrcamentos->bind_param(
        "ssiii",
        $inicioPeriodo,
        $fimPeriodo,
        $idUsuario,
        $mes,
        $ano
    );

    $stmtOrcamentos->execute();

    $resultadoOrcamentos = $stmtOrcamentos->get_result();

    while ($orcamento = $resultadoOrcamentos->fetch_assoc()) {

        $limiteOrcamento = (float) $orcamento["vl_limite"];
        $gastoOrcamento = (float) $orcamento["total_gasto"];

        $disponivel = $limiteOrcamento - $gastoOrcamento;

        $percentual = $limiteOrcamento > 0
            ? ($gastoOrcamento / $limiteOrcamento) * 100
            : 0;

        $orcamento["disponivel"] = $disponivel;
        $orcamento["percentual"] = $percentual;

        $orcamentos[] = $orcamento;

        $totalLimites += $limiteOrcamento;
        $totalGastos += $gastoOrcamento;
    }

    $stmtOrcamentos->close();

    $totalOrcamentos = count($orcamentos);
    $totalDisponivel = $totalLimites - $totalGastos;

} catch (Throwable $e) {

    $erroOrcamentos = true;

}

// ========== - Percentual Geral - ========== \\

$percentualGeral = $totalLimites > 0
    ? ($totalGastos / $totalLimites) * 100
    : 0;

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Orçamento | CashControl</title>

    <link rel="stylesheet" href="css/orcamento.css">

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

            <a href="orcamento.php" class="menu-item ativo">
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

    <!-- ========== - Área Principal - ========== -->

    <main class="conteudo">

        <!-- ========== - Barra Superior - ========== -->

        <header class="topbar">

            <div class="topbar-titulo">

                <strong>Orçamento</strong>

                <span>
                    Organize seus limites e acompanhe seus gastos.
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

        <!-- ========== - Conteúdo Interno - ========== -->

        <div class="conteudo-interno">

            <!-- ========== - Cabeçalho da Página - ========== -->

            <section class="pagina-cabecalho">

                <div>
                    <h1>Meu orçamento</h1>
                    <p>Acompanhe seus limites e mantenha seus gastos organizados.</p>
                </div>

                <button type="button" class="botao-principal" onclick="abrirModal()">
                    <i class="bi bi-plus-lg"></i>
                    Novo orçamento
                </button>

            </section>

            <!-- ========== - Mensagem - ========== -->

            <?php if ($mensagem): ?>

                <div class="mensagem <?= escapar($tipoMensagem) ?>">
                    <i class="bi <?= $tipoMensagem === "sucesso" ? "bi-check-circle-fill" : "bi-exclamation-circle-fill" ?>"></i>
                    <span><?= escapar($mensagem) ?></span>
                </div>

            <?php endif; ?>

            <!-- ========== - Filtro de Período - ========== -->

            <section class="filtro-periodo painel-card">

                <div class="filtro-titulo">
                    <i class="bi bi-calendar-month"></i>
                    <div>
                        <strong>Período do orçamento</strong>
                        <span>Selecione o mês e o ano que deseja consultar.</span>
                    </div>
                </div>

                <form method="GET" class="filtro-form">

                    <select name="mes" aria-label="Mês">

                        <?php foreach ($nomesMeses as $numeroMes => $nomeMes): ?>

                            <option
                                value="<?= $numeroMes ?>"
                                <?= $mes === $numeroMes ? "selected" : "" ?>
                            >
                                <?= escapar($nomeMes) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select name="ano" aria-label="Ano">

                        <?php for ($anoOpcao = $anoAtual - 2; $anoOpcao <= $anoAtual + 3; $anoOpcao++): ?>

                            <option
                                value="<?= $anoOpcao ?>"
                                <?= $ano === $anoOpcao ? "selected" : "" ?>
                            >
                                <?= $anoOpcao ?>
                            </option>

                        <?php endfor; ?>

                    </select>

                    <button type="submit" class="botao-filtrar">
                        <i class="bi bi-funnel"></i>
                        Filtrar
                    </button>

                </form>

            </section>

            <!-- ========== - Indicadores - ========== -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-wallet2"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Limite total</span>
                        <strong><?= formatarMoeda($totalLimites) ?></strong>
                        <small>Valor planejado para o período</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone vermelho">
                        <i class="bi bi-arrow-down-circle"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Total gasto</span>
                        <strong><?= formatarMoeda($totalGastos) ?></strong>
                        <small>Despesas confirmadas</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-piggy-bank"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Disponível</span>
                        <strong class="<?= $totalDisponivel < 0 ? 'valor-negativo' : '' ?>">
                            <?= formatarMoeda($totalDisponivel) ?>
                        </strong>
                        <small>Limite restante dos orçamentos</small>
                    </div>

                </article>

            </section>

            <!-- ========== - Visão Geral - ========== -->

            <section class="painel-card resumo-orcamento">

                <div class="painel-cabecalho">

                    <div>
                        <h2>
                            <i class="bi bi-graph-up-arrow"></i>
                            Visão geral
                        </h2>

                        <p class="subtitulo-painel">
                            Acompanhamento dos seus gastos no período selecionado.
                        </p>
                    </div>

                    <span class="contador-orcamentos">
                        <?= $totalOrcamentos ?>
                        <?= $totalOrcamentos === 1 ? "orçamento" : "orçamentos" ?>
                    </span>

                </div>

                <div class="resumo-conteudo">

                    <div class="resumo-textos">
                        <span>Você utilizou</span>

                        <strong>
                            <?= number_format($percentualGeral, 1, ",", ".") ?>%
                        </strong>

                        <small>
                            do limite total planejado
                        </small>
                    </div>

                    <div class="barra-progresso geral">

                        <div
                            class="barra-preenchimento <?= $percentualGeral >= 100 ? 'excedido' : '' ?>"
                            style="width: <?= min($percentualGeral, 100) ?>%;"
                        ></div>

                    </div>

                    <div class="resumo-legenda">
                        <span>
                            <i class="ponto gasto"></i>
                            Gasto: <?= formatarMoeda($totalGastos) ?>
                        </span>

                        <span>
                            <i class="ponto limite"></i>
                            Limite: <?= formatarMoeda($totalLimites) ?>
                        </span>
                    </div>

                </div>

            </section>

            <!-- ========== - Lista de Orçamentos - ========== -->

            <section class="secao-orcamentos">

                <div class="secao-cabecalho">

                    <div>
                        <h2>Orçamentos por categoria</h2>
                        <p>Acompanhe quanto já foi gasto em cada categoria.</p>
                    </div>

                </div>

                <?php if ($erroOrcamentos): ?>

                    <div class="painel-card estado-vazio">
                        <i class="bi bi-exclamation-circle"></i>
                        <strong>Não foi possível carregar os orçamentos.</strong>
                        <p>Verifique a conexão com o banco de dados.</p>
                    </div>

                <?php elseif (empty($orcamentos)): ?>

                    <div class="painel-card estado-vazio">

                        <div class="estado-icone">
                            <i class="bi bi-pie-chart"></i>
                        </div>

                        <strong>Nenhum orçamento cadastrado</strong>

                        <p>
                            Cadastre um orçamento para começar a acompanhar
                            seus gastos por categoria.
                        </p>

                        <button type="button" class="botao-principal" onclick="abrirModal()">
                            <i class="bi bi-plus-lg"></i>
                            Criar primeiro orçamento
                        </button>

                    </div>

                <?php else: ?>

                    <div class="orcamentos-grid">

                        <?php foreach ($orcamentos as $orcamento): ?>

                            <?php

                            $cor = $orcamento["ds_cor"] ?? "#168BFF";

                            if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $cor)) {
                                $cor = "#168BFF";
                            }

                            $icone = $orcamento["ds_icone"] ?? "bi-tag";

                            // ========== - Evita Classes Inválidas no Ícone - ========== \\

                            if (!preg_match('/^[a-zA-Z0-9-]+$/', $icone)) {
                                $icone = "bi-tag";
                            }

                            $percentual = (float) $orcamento["percentual"];

                            if ($percentual >= 100) {
                                $statusClasse = "excedido";
                                $statusTexto = "Limite ultrapassado";
                            } elseif ($percentual >= 80) {
                                $statusClasse = "atencao";
                                $statusTexto = "Atenção ao limite";
                            } else {
                                $statusClasse = "normal";
                                $statusTexto = "Dentro do limite";
                            }

                            ?>

                            <article class="orcamento-card">

                                <div class="orcamento-card-topo">

                                    <div class="categoria-identificacao">

                                        <div
                                            class="categoria-icone"
                                            style="background-color: <?= escapar($cor) ?>20; color: <?= escapar($cor) ?>;"
                                        >
                                            <i class="bi <?= escapar($icone) ?>"></i>
                                        </div>

                                        <div>
                                            <strong><?= escapar($orcamento["nm_categoria"]) ?></strong>
                                            <span><?= escapar($nomesMeses[(int)$orcamento["nr_mes"]]) ?> de <?= (int)$orcamento["nr_ano"] ?></span>
                                        </div>

                                    </div>

                                    <form method="POST" onsubmit="return confirm('Deseja realmente excluir este orçamento?');">

                                        <input
                                            type="hidden"
                                            name="id_orcamento"
                                            value="<?= (int)$orcamento["cd_orcamento"] ?>"
                                        >

                                        <input type="hidden" name="mes" value="<?= $mes ?>">
                                        <input type="hidden" name="ano" value="<?= $ano ?>">

                                        <button
                                            type="submit"
                                            name="excluir_orcamento"
                                            class="botao-excluir"
                                            title="Excluir orçamento"
                                            aria-label="Excluir orçamento"
                                        >
                                            <i class="bi bi-trash3"></i>
                                        </button>

                                    </form>

                                </div>

                                <div class="orcamento-valores">

                                    <div>
                                        <span>Gasto até agora</span>
                                        <strong><?= formatarMoeda($orcamento["total_gasto"]) ?></strong>
                                    </div>

                                    <div class="valor-limite">
                                        <span>Limite</span>
                                        <strong><?= formatarMoeda($orcamento["vl_limite"]) ?></strong>
                                    </div>

                                </div>

                                <div class="barra-progresso">

                                    <div
                                        class="barra-preenchimento <?= escapar($statusClasse) ?>"
                                        style="width: <?= min($percentual, 100) ?>%;"
                                    ></div>

                                </div>

                                <div class="orcamento-rodape">

                                    <span class="status-orcamento <?= escapar($statusClasse) ?>">
                                        <?= escapar($statusTexto) ?>
                                    </span>

                                    <strong class="<?= $orcamento["disponivel"] < 0 ? "valor-negativo" : "" ?>">
                                        <?= number_format($percentual, 1, ",", ".") ?>%
                                    </strong>

                                </div>

                                <div class="disponivel-info">

                                    <span>
                                        <?= $orcamento["disponivel"] >= 0 ? "Ainda disponível" : "Valor excedido" ?>
                                    </span>

                                    <strong class="<?= $orcamento["disponivel"] < 0 ? "valor-negativo" : "" ?>">
                                        <?= formatarMoeda(abs($orcamento["disponivel"])) ?>
                                    </strong>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- ========== - Rodapé - ========== -->

            <footer class="rodape">
                <span>© <?= date("Y") ?> CashControl - Todos os direitos reservados.</span>
            </footer>

        </div>

    </main>

</div>

<!-- ========== - Modal - Novo Orçamento - ========== -->

<div class="modal-overlay" id="modalOrcamento">

    <div class="modal">

        <div class="modal-cabecalho">

            <div>
                <h2>Novo orçamento</h2>
                <p>Defina um limite de gastos para uma categoria.</p>
            </div>

            <button type="button" class="modal-fechar" onclick="fecharModal()">
                <i class="bi bi-x-lg"></i>
            </button>

        </div>

        <form method="POST" class="form-orcamento">

            <div class="campo">

                <label for="id_categoria">Categoria</label>

                <select name="id_categoria" id="id_categoria" required>

                    <option value="">Selecione uma categoria</option>

                    <?php foreach ($categorias as $categoria): ?>

                        <option value="<?= (int)$categoria["cd_categoria"] ?>">
                            <?= escapar($categoria["nm_categoria"]) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="campo">

                <label for="limite">Limite de gastos</label>

                <div class="campo-valor">
                    <span>R$</span>

                    <input
                        type="number"
                        name="limite"
                        id="limite"
                        placeholder="0,00"
                        min="0.01"
                        step="0.01"
                        required
                    >
                </div>

            </div>

            <div class="campos-periodo">

                <div class="campo">

                    <label for="mes">Mês</label>

                    <select name="mes" id="mes" required>

                        <?php foreach ($nomesMeses as $numeroMes => $nomeMes): ?>

                            <option
                                value="<?= $numeroMes ?>"
                                <?= $mes === $numeroMes ? "selected" : "" ?>
                            >
                                <?= escapar($nomeMes) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="campo">

                    <label for="ano">Ano</label>

                    <select name="ano" id="ano" required>

                        <?php for ($anoOpcao = $anoAtual - 2; $anoOpcao <= $anoAtual + 3; $anoOpcao++): ?>

                            <option
                                value="<?= $anoOpcao ?>"
                                <?= $ano === $anoOpcao ? "selected" : "" ?>
                            >
                                <?= $anoOpcao ?>
                            </option>

                        <?php endfor; ?>

                    </select>

                </div>

            </div>

            <?php if ($erroCategorias): ?>

                <p class="aviso-formulario">
                    Não foi possível carregar as categorias.
                </p>

            <?php elseif (empty($categorias)): ?>

                <p class="aviso-formulario">
                    Você ainda não possui categorias de despesa cadastradas.
                </p>

            <?php endif; ?>

            <div class="modal-acoes">

                <button type="button" class="botao-cancelar" onclick="fecharModal()">
                    Cancelar
                </button>

                <button
                    type="submit"
                    name="cadastrar_orcamento"
                    class="botao-principal"
                    <?= $erroCategorias || empty($categorias) ? "disabled" : "" ?>
                >
                    <i class="bi bi-check-lg"></i>
                    Salvar orçamento
                </button>

            </div>

        </form>

    </div>

</div>

<script>

// ========== - Modal de Orçamento - ========== \\

const modalOrcamento = document.getElementById("modalOrcamento");

function abrirModal() {
    modalOrcamento.classList.add("ativo");
    document.body.style.overflow = "hidden";
}

function fecharModal() {
    modalOrcamento.classList.remove("ativo");
    document.body.style.overflow = "";
}

modalOrcamento.addEventListener("click", function(event) {

    if (event.target === modalOrcamento) {
        fecharModal();
    }

});

document.addEventListener("keydown", function(event) {

    if (event.key === "Escape") {
        fecharModal();
    }

});

// Abre novamente o modal caso o cadastro tenha retornado com erro.

<?php if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cadastrar_orcamento"]) && $tipoMensagem === "erro"): ?>
abrirModal();
<?php endif; ?>

</script>

</body>
</html>