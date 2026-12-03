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

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: login.php");
    exit;
}

// ========== - Conferir Conexão - ========== \\

if (!isset($conexao) || !($conexao instanceof mysqli)) {
    die("Não foi possível conectar ao banco de dados.");
}

// ========== - Dados do Usuário - ========== \\

$idUsuario = (int) $_SESSION["usuario_id"];
$nomeUsuario = $_SESSION["usuario_nome"] ?? "Usuário";
$loginUsuario = $_SESSION["usuario_login"] ?? "usuario";

// ========== - Período Atual - ========== \\

$mesAtual = (int) date("m");
$anoAtual = (int) date("Y");

// ========== - Funções - ========== \\

function formatarMoeda($valor)
{
    return "R$ " . number_format((float) $valor, 2, ",", ".");
}

function escapar($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, "UTF-8");
}

function formatarData($data)
{
    if (empty($data)) {
        return "Não definido";
    }

    $timestamp = strtotime($data);

    return $timestamp ? date("d/m/Y", $timestamp) : "Não definido";
}

function executarConsulta($conexao, $sql, $tipos = "", ...$parametros)
{
    $stmt = $conexao->prepare($sql);

    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta: " . $conexao->error);
    }

    if ($tipos !== "") {
        $stmt->bind_param($tipos, ...$parametros);
    }

    if (!$stmt->execute()) {
        throw new Exception("Erro ao executar consulta: " . $stmt->error);
    }

    return $stmt;
}

function registrarErroDashboard($e)
{
    error_log("[CashControl Dashboard] " . $e->getMessage());
}

function obterCorValida($cor, $padrao = "#2563EB")
{
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $cor)) {
        return $padrao;
    }

    return $cor;
}

// ========== - Variáveis - ========== \\

// ========== - Contas - ========== \\

$contas = [];
$totalContas = 0;
$totalSaldoInicial = 0;
$saldoDisponivel = 0;
$erroContas = false;

// ========== - Lançamentos - ========== \\

$totalReceitas = 0;
$totalDespesas = 0;
$totalMovimentado = 0;
$resultadoMes = 0;
$ultimosLancamentos = [];
$erroLancamentos = false;

// ========== - Resumo dos Últimos Seis Meses - ========== \\

$resumoMensal = [];
$totalMovimentadoResumo = 0;

$valorMaximoGrafico = 0;
$intervaloGrafico = 100;
$limiteGrafico = 400;

// ========== - Metas - ========== \\

$metas = [];
$totalMetas = 0;
$erroMetas = false;

// ========== - Cartôes - ========== \\

$cartoes = [];
$totalCartoes = 0;
$erroCartoes = false;

// ========== - Orçamentos - ========== \\

$orcamentos = [];
$erroOrcamentos = false;

// ========== - Carregar Contas e Calcular Saldo Atual - ========== \\

try {

    $sql = "
        SELECT
            c.cd_conta,
            c.nm_conta,
            c.ds_tipo,
            c.vl_saldo_inicial,
            c.ds_cor,

            (
                c.vl_saldo_inicial

                + COALESCE((
                    SELECT SUM(
                        CASE
                            WHEN l.ds_tipo = 'Receita'
                                THEN l.vl_lancamento
                            WHEN l.ds_tipo = 'Despesa'
                                THEN -l.vl_lancamento
                            ELSE 0
                        END
                    )
                    FROM tb_lancamentos l
                    WHERE l.id_conta = c.cd_conta
                      AND l.id_usuario = c.id_usuario
                      AND l.ds_status = 'Confirmado'
                ), 0)

                + COALESCE((
                    SELECT SUM(t.vl_transferencia)
                    FROM tb_transferencias t
                    WHERE t.id_conta_destino = c.cd_conta
                      AND t.id_usuario = c.id_usuario
                ), 0)

                - COALESCE((
                    SELECT SUM(t.vl_transferencia)
                    FROM tb_transferencias t
                    WHERE t.id_conta_origem = c.cd_conta
                      AND t.id_usuario = c.id_usuario
                ), 0)

            ) AS saldo_atual

        FROM tb_contas c

        WHERE c.id_usuario = ?

        ORDER BY c.nm_conta ASC
    ";

    $stmt = executarConsulta($conexao, $sql, "i", $idUsuario);

    $resultado = $stmt->get_result();

    while ($conta = $resultado->fetch_assoc()) {

        $conta["vl_saldo_inicial"] = (float) $conta["vl_saldo_inicial"];
        $conta["saldo_atual"] = (float) $conta["saldo_atual"];

        $contas[] = $conta;

        $totalSaldoInicial += $conta["vl_saldo_inicial"];
        $saldoDisponivel += $conta["saldo_atual"];
    }

    $totalContas = count($contas);

    $stmt->close();

} catch (Throwable $e) {

    $erroContas = true;
    registrarErroDashboard($e);
}

// ========== - Carregar Resumo Financeiro dos Últimos Seis Meses - ========== \\

try {

    $mesesNomes = [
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

    $mesesAbreviados = [
        1 => "Jan",
        2 => "Fev",
        3 => "Mar",
        4 => "Abr",
        5 => "Mai",
        6 => "Jun",
        7 => "Jul",
        8 => "Ago",
        9 => "Set",
        10 => "Out",
        11 => "Nov",
        12 => "Dez"
    ];

    $dataAtualResumo = new DateTimeImmutable("first day of this month");

    $dataInicioResumo = $dataAtualResumo->modify("-5 months");

    $dataFimResumo = $dataAtualResumo->modify("+1 month");

    $dataInicioConsulta = $dataInicioResumo->format("Y-m-d");
    $dataFimConsulta = $dataFimResumo->format("Y-m-d");

    for ($i = 0; $i < 6; $i++) {

        $dataMes = $dataInicioResumo->modify("+{$i} months");

        $chaveMes = $dataMes->format("Y-m");

        $numeroMes = (int) $dataMes->format("n");
        $anoMes = (int) $dataMes->format("Y");

        $resumoMensal[$chaveMes] = [
            "mes" => $mesesNomes[$numeroMes],
            "mes_abreviado" => $mesesAbreviados[$numeroMes],
            "ano" => $anoMes,
            "receitas" => 0,
            "despesas" => 0,
            "resultado" => 0,
            "atual" => (
                $numeroMes === $mesAtual &&
                $anoMes === $anoAtual
            )
        ];
    }

    $sql = "
        SELECT
            YEAR(dt_lancamento) AS ano,
            MONTH(dt_lancamento) AS mes,
            ds_tipo,
            COALESCE(SUM(vl_lancamento), 0) AS total

        FROM tb_lancamentos

        WHERE id_usuario = ?
          AND dt_lancamento >= ?
          AND dt_lancamento < ?
          AND ds_status = 'Confirmado'

        GROUP BY
            YEAR(dt_lancamento),
            MONTH(dt_lancamento),
            ds_tipo

        ORDER BY
            ano ASC,
            mes ASC
    ";

    $stmt = executarConsulta(
        $conexao,
        $sql,
        "iss",
        $idUsuario,
        $dataInicioConsulta,
        $dataFimConsulta
    );

    $resultado = $stmt->get_result();

    while ($linha = $resultado->fetch_assoc()) {

        $chaveMes = sprintf(
            "%04d-%02d",
            (int) $linha["ano"],
            (int) $linha["mes"]
        );

        if (!isset($resumoMensal[$chaveMes])) {
            continue;
        }

        $valor = (float) $linha["total"];

        if ($linha["ds_tipo"] === "Receita") {
            $resumoMensal[$chaveMes]["receitas"] = $valor;
        }

        if ($linha["ds_tipo"] === "Despesa") {
            $resumoMensal[$chaveMes]["despesas"] = $valor;
        }
    }

    $stmt->close();

    foreach ($resumoMensal as &$mesResumo) {

        $mesResumo["resultado"] =
            $mesResumo["receitas"] - $mesResumo["despesas"];

        $totalMovimentadoResumo +=
            $mesResumo["receitas"] + $mesResumo["despesas"];

        $valorMaximoGrafico = max(
            $valorMaximoGrafico,
            $mesResumo["receitas"],
            $mesResumo["despesas"]
        );

        if ($mesResumo["atual"]) {

            $totalReceitas = $mesResumo["receitas"];
            $totalDespesas = $mesResumo["despesas"];
        }
    }

    unset($mesResumo);

    if ($valorMaximoGrafico > 0) {

        $intervaloGrafico = max(
            100,
            ceil(($valorMaximoGrafico / 4) / 100) * 100
        );

        $limiteGrafico = $intervaloGrafico * 4;
    }

} catch (Throwable $e) {

    $erroLancamentos = true;
    registrarErroDashboard($e);
}

// ========== - Resultado do Mês - ========== \\

$totalMovimentado = $totalReceitas + $totalDespesas;

$resultadoMes = $totalReceitas - $totalDespesas;

// ========== - Carregar Últimos Lançamentos - ========== \\

try {

    $sql = "
        SELECT
            l.cd_lancamento,
            l.ds_descricao,
            l.vl_lancamento,
            l.ds_tipo,
            l.dt_lancamento,
            l.ds_status,
            c.nm_categoria

        FROM tb_lancamentos l

        LEFT JOIN tb_categorias c
            ON c.cd_categoria = l.id_categoria
           AND c.id_usuario = l.id_usuario

        WHERE l.id_usuario = ?
          AND l.ds_status <> 'Cancelado'

        ORDER BY
            l.dt_lancamento DESC,
            l.cd_lancamento DESC

        LIMIT 5
    ";

    $stmt = executarConsulta($conexao, $sql, "i", $idUsuario);

    $resultado = $stmt->get_result();

    while ($linha = $resultado->fetch_assoc()) {
        $ultimosLancamentos[] = $linha;
    }

    $stmt->close();

} catch (Throwable $e) {

    $erroLancamentos = true;
    registrarErroDashboard($e);
}

// ========== - Carregar Metas - ========== \\

try {

    $sql = "
        SELECT
            cd_meta,
            nm_meta,
            vl_objetivo,
            vl_atual,
            dt_limite,
            ds_status

        FROM tb_metas

        WHERE id_usuario = ?

        ORDER BY
            CASE
                WHEN ds_status IN ('Ativa', 'Ativo') THEN 0
                ELSE 1
            END,
            dt_limite IS NULL,
            dt_limite ASC,
            cd_meta DESC

        LIMIT 3
    ";

    $stmt = executarConsulta($conexao, $sql, "i", $idUsuario);

    $resultado = $stmt->get_result();

    while ($meta = $resultado->fetch_assoc()) {

        $meta["vl_objetivo"] = (float) $meta["vl_objetivo"];
        $meta["vl_atual"] = (float) $meta["vl_atual"];

        $metas[] = $meta;
    }

    $stmt->close();

    $sqlTotal = "
        SELECT COUNT(*) AS total
        FROM tb_metas
        WHERE id_usuario = ?
    ";

    $stmt = executarConsulta($conexao, $sqlTotal, "i", $idUsuario);

    $resultado = $stmt->get_result();
    $dadosTotal = $resultado->fetch_assoc();

    $totalMetas = (int) ($dadosTotal["total"] ?? 0);

    $stmt->close();

} catch (Throwable $e) {

    $erroMetas = true;
    registrarErroDashboard($e);
}

// ========== - Carregar Cartôes - ========== \\

try {

    $sql = "
        SELECT
            cd_cartao,
            nm_cartao,
            nm_bandeira,
            nr_ultimos_digitos,
            vl_limite,
            ds_cor

        FROM tb_cartoes

        WHERE id_usuario = ?
          AND ds_status = 'Ativo'

        ORDER BY cd_cartao DESC

        LIMIT 3
    ";

    $stmt = executarConsulta($conexao, $sql, "i", $idUsuario);

    $resultado = $stmt->get_result();

    while ($cartao = $resultado->fetch_assoc()) {

        $cartao["vl_limite"] = (float) $cartao["vl_limite"];

        $cartoes[] = $cartao;
    }

    $stmt->close();

    $sqlTotal = "
        SELECT COUNT(*) AS total
        FROM tb_cartoes
        WHERE id_usuario = ?
          AND ds_status = 'Ativo'
    ";

    $stmt = executarConsulta($conexao, $sqlTotal, "i", $idUsuario);

    $resultado = $stmt->get_result();
    $dadosTotal = $resultado->fetch_assoc();

    $totalCartoes = (int) ($dadosTotal["total"] ?? 0);

    $stmt->close();

} catch (Throwable $e) {

    $erroCartoes = true;
    registrarErroDashboard($e);
}

// ========== - Carregar Orçamentos do Mês - ========== \\

try {

    $sql = "
        SELECT
            o.cd_orcamento,
            o.vl_limite,
            o.nr_mes,
            o.nr_ano,
            c.nm_categoria,

            COALESCE((
                SELECT SUM(l.vl_lancamento)

                FROM tb_lancamentos l

                WHERE l.id_usuario = o.id_usuario
                  AND l.id_categoria = o.id_categoria
                  AND l.ds_tipo = 'Despesa'
                  AND l.ds_status = 'Confirmado'
                  AND MONTH(l.dt_lancamento) = o.nr_mes
                  AND YEAR(l.dt_lancamento) = o.nr_ano

            ), 0) AS total_gasto

        FROM tb_orcamentos o

        INNER JOIN tb_categorias c
            ON c.cd_categoria = o.id_categoria
           AND c.id_usuario = o.id_usuario

        WHERE o.id_usuario = ?
          AND o.nr_mes = ?
          AND o.nr_ano = ?

        ORDER BY o.vl_limite DESC

        LIMIT 4
    ";

    $stmt = executarConsulta(
        $conexao,
        $sql,
        "iii",
        $idUsuario,
        $mesAtual,
        $anoAtual
    );

    $resultado = $stmt->get_result();

    while ($orcamento = $resultado->fetch_assoc()) {

        $orcamento["vl_limite"] = (float) $orcamento["vl_limite"];
        $orcamento["total_gasto"] = (float) $orcamento["total_gasto"];

        $orcamentos[] = $orcamento;
    }

    $stmt->close();

} catch (Throwable $e) {

    $erroOrcamentos = true;
    registrarErroDashboard($e);
}

// ========== - Dados de Apresentação - ========== \\

$primeiroNome = trim(explode(" ", $nomeUsuario)[0]);

if ($primeiroNome === "") {
    $primeiroNome = "Usuário";
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Início | CashControl</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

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

            <a href="dashboard.php" class="menu-item ativo">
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
                <strong>Dashboard</strong>
                <span>Acompanhe sua vida financeira em um só lugar.</span>
            </div>

            <div class="topbar-acoes">

                <div class="topbar-data">
                    <i class="bi bi-calendar3"></i>
                    <span><?= date("d/m/Y") ?></span>
                </div>

                <a
                    href="configuracoes.php"
                    class="botao-notificacao"
                    aria-label="Notificações"
                    title="Notificações"
                >
                    <i class="bi bi-bell"></i>
                </a>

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

        <div class="conteudo-interno">

            <!-- ========== - Saudação - ========== -->

            <section class="boas-vindas">

                <div>
                    <h1>Olá, <?= escapar($primeiroNome) ?>!</h1>

                    <p>
                        Aqui está seu resumo financeiro de <?= date("m/Y") ?>.
                    </p>
                </div>

            </section>

             <!-- ========== - Indicadores - ========== -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-wallet2"></i>
                    </div>

                    <div class="indicador-info">

                        <span>Saldo disponível</span>

                        <strong>
                            <?= $erroContas ? "Indisponível" : formatarMoeda($saldoDisponivel) ?>
                        </strong>

                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-arrow-up"></i>
                    </div>

                    <div class="indicador-info">

                        <span>Receitas do mês</span>

                        <strong>
                            <?= $erroLancamentos ? "Indisponível" : formatarMoeda($totalReceitas) ?>
                        </strong>

                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone vermelho">
                        <i class="bi bi-arrow-down"></i>
                    </div>

                    <div class="indicador-info">

                        <span>Despesas do mês</span>

                        <strong>
                            <?= $erroLancamentos ? "Indisponível" : formatarMoeda($totalDespesas) ?>
                        </strong>

                    </div>

                </article>

            </section>

            <!-- ========== - Painel Principal - ========== -->

            <section class="painel-principal">

                <!-- ========== - Resumo Financeiro - ========== -->

                <article class="painel-card grafico-card">

                    <div class="painel-cabecalho">

                        <h2>
                            <i class="bi bi-bar-chart-fill"></i>
                            Resumo financeiro
                        </h2>

                        <span class="periodo-atual">
                            Últimos 6 meses
                        </span>

                    </div>

                    <?php if ($erroLancamentos): ?>

                        <div class="grafico-vazio">

                            <div class="grafico-icone">
                                <i class="bi bi-exclamation-circle"></i>
                            </div>

                            <strong>Não foi possível carregar o resumo.</strong>

                            <p>
                                Verifique os lançamentos cadastrados.
                            </p>

                        </div>

                    <?php elseif ($totalMovimentadoResumo <= 0): ?>

                        <div class="grafico-vazio">

                            <div class="grafico-icone">
                                <i class="bi bi-bar-chart-line"></i>
                            </div>

                            <strong>Nenhuma movimentação encontrada</strong>

                            <p>
                                Quando você registrar receitas e despesas,
                                os valores aparecerão neste gráfico.
                            </p>

                        </div>

                    <?php else: ?>

                        <div class="grafico-barras-container">

                            <!-- ========== - Escala de Valores à Esquerda - ========== -->

                            <div class="grafico-eixo-y">

                                <?php for ($i = 4; $i >= 0; $i--): ?>

                                    <span>
                                        <?= formatarMoeda($intervaloGrafico * $i) ?>
                                    </span>

                                <?php endfor; ?>

                            </div>

                            <!-- ========== - Área do Gráfico - ========== -->

                            <div class="grafico-conteudo">

                                <div class="grafico-area">

                                    <!-- ========== - Linhas Horizontais - ========== -->

                                    <div class="grafico-linhas">

                                        <?php for ($i = 0; $i < 5; $i++): ?>
                                            <span></span>
                                        <?php endfor; ?>

                                    </div>

                                    <!-- ========== - Barras - ========== -->

                                    <div class="grafico-colunas">

                                        <?php foreach ($resumoMensal as $mesResumo): ?>

                                            <?php

                                            $alturaReceita = $limiteGrafico > 0
                                                ? ($mesResumo["receitas"] / $limiteGrafico) * 100
                                                : 0;

                                            $alturaDespesa = $limiteGrafico > 0
                                                ? ($mesResumo["despesas"] / $limiteGrafico) * 100
                                                : 0;

                                            ?>

                                            <div class="grafico-grupo <?= $mesResumo["atual"] ? 'mes-atual' : '' ?>">

                                                <div class="grafico-barras">

                                                    <div
                                                        class="barra barra-receita"
                                                        style="height: <?= $alturaReceita ?>%;"
                                                        title="Receitas: <?= escapar(formatarMoeda($mesResumo["receitas"])) ?>"
                                                    ></div>

                                                    <div
                                                        class="barra barra-despesa"
                                                        style="height: <?= $alturaDespesa ?>%;"
                                                        title="Despesas: <?= escapar(formatarMoeda($mesResumo["despesas"])) ?>"
                                                    ></div>

                                                </div>

                                            </div>

                                        <?php endforeach; ?>

                                    </div>

                                </div>

                                <!-- ========== - Meses no Eixo Horizontal - ========== -->

                                <div class="grafico-meses">

                                    <?php foreach ($resumoMensal as $mesResumo): ?>

                                        <span class="<?= $mesResumo["atual"] ? 'mes-atual' : '' ?>">
                                            <?= escapar($mesResumo["mes_abreviado"]) ?>
                                            <?php if ($mesResumo["atual"]): ?>
                                                <small>Atual</small>
                                            <?php endif; ?>
                                        </span>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        </div>

                        <!-- ========== - Legenda - ========== -->

                        <div class="grafico-legenda">

                            <span>
                                <i class="legenda-ponto receita"></i>
                                Receitas
                            </span>

                            <span>
                                <i class="legenda-ponto despesa"></i>
                                Despesas
                            </span>

                        </div>

                    <?php endif; ?>

                </article>

                <div class="coluna-direita">

                    <!-- ========== - Metas - ========== -->

                    <article class="painel-card">

                        <div class="painel-cabecalho">

                            <h2>
                                <i class="bi bi-bullseye"></i>
                                Metas
                            </h2>

                            <a href="metas.php" class="link-indisponivel">
                                Ver todas <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                        <?php if ($erroMetas): ?>

                            <div class="bloco-vazio pequeno">

                                <div class="vazio-icone roxo">
                                    <i class="bi bi-exclamation-circle"></i>
                                </div>

                                <div>
                                    <strong>Não foi possível carregar as metas</strong>
                                    <p>Verifique os dados cadastrados.</p>
                                </div>

                            </div>

                        <?php elseif (empty($metas)): ?>

                            <div class="bloco-vazio pequeno">

                                <div class="vazio-icone roxo">
                                    <i class="bi bi-flag"></i>
                                </div>

                                <div>
                                    <strong>Nenhuma meta cadastrada</strong>
                                    <p>Suas metas financeiras aparecerão aqui.</p>
                                </div>

                            </div>

                        <?php else: ?>

                            <div class="dados-lista">

                                <?php foreach ($metas as $meta): ?>

                                    <?php

                                    $objetivo = (float) $meta["vl_objetivo"];
                                    $atual = (float) $meta["vl_atual"];

                                    $progresso = $objetivo > 0
                                        ? min(100, max(0, ($atual / $objetivo) * 100))
                                        : 0;

                                    ?>

                                    <div class="mini-meta">

                                        <div class="mini-meta-topo">

                                            <strong>
                                                <?= escapar($meta["nm_meta"]) ?>
                                            </strong>

                                            <span>
                                                <?= number_format($progresso, 0) ?>%
                                            </span>

                                        </div>

                                        <div class="mini-progresso">
                                            <div style="width: <?= $progresso ?>%"></div>
                                        </div>

                                        <small>
                                            <?= formatarMoeda($atual) ?>
                                            de
                                            <?= formatarMoeda($objetivo) ?>
                                        </small>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </article>

                    <!-- ========== - Cartões - ========== -->

                    <article class="painel-card">

                        <div class="painel-cabecalho">

                            <h2>
                                <i class="bi bi-credit-card"></i>
                                Meus Cartões
                            </h2>

                            <a href="meus_cartoes.php" class="link-indisponivel">
                                Ver todos <i class="bi bi-arrow-right"></i>
                            </a>

                        </div>

                        <?php if ($erroCartoes): ?>

                            <div class="bloco-vazio pequeno">

                                <div class="vazio-icone azul">
                                    <i class="bi bi-exclamation-circle"></i>
                                </div>

                                <div>
                                    <strong>Não foi possível carregar os cartões</strong>
                                    <p>Verifique os dados cadastrados.</p>
                                </div>

                            </div>

                        <?php elseif (empty($cartoes)): ?>

                            <div class="bloco-vazio pequeno">

                                <div class="vazio-icone azul">
                                    <i class="bi bi-credit-card-2-front"></i>
                                </div>

                                <div>
                                    <strong>Nenhum cartão cadastrado</strong>
                                    <p>Seus cartões aparecerão aqui.</p>
                                </div>

                            </div>

                        <?php else: ?>

                            <div class="dados-lista">

                                <?php foreach ($cartoes as $cartao): ?>

                                    <?php
                                    $corCartao = obterCorValida($cartao["ds_cor"]);
                                    ?>

                                    <div class="mini-cartao">

                                        <div
                                            class="mini-cartao-icone"
                                            style="background-color: <?= escapar($corCartao) ?>20; color: <?= escapar($corCartao) ?>;"
                                        >
                                            <i class="bi bi-credit-card-2-front"></i>
                                        </div>

                                        <div class="mini-cartao-dados">

                                            <strong>
                                                <?= escapar($cartao["nm_cartao"]) ?>
                                            </strong>

                                            <small>
                                                <?= escapar($cartao["nm_bandeira"] ?? "Cartão") ?>
                                                •••• <?= escapar($cartao["nr_ultimos_digitos"]) ?>
                                            </small>

                                            <span>
                                                Limite: <?= formatarMoeda($cartao["vl_limite"]) ?>
                                            </span>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </article>

                </div>

            </section>

            <!-- ========== - Painel Inferior - ========== -->

            <section class="painel-inferior">

                <!-- ========== - Últimos Lançamentos - ========== -->

                <article class="painel-card lancamentos-card">

                    <div class="painel-cabecalho">

                        <h2>
                            <i class="bi bi-list-ul"></i>
                            Últimos lançamentos
                        </h2>

                        <a href="transacoes.php" class="link-indisponivel">
                            Ver todos <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                    <?php if ($erroLancamentos): ?>

                        <div class="lista-vazia">

                            <i class="bi bi-exclamation-circle"></i>

                            <strong>
                                Não foi possível carregar os lançamentos.
                            </strong>

                        </div>

                    <?php elseif (empty($ultimosLancamentos)): ?>

                        <div class="lista-vazia">

                            <i class="bi bi-receipt"></i>

                            <strong>Nenhum lançamento encontrado</strong>

                            <p>
                                Suas movimentações recentes aparecerão aqui.
                            </p>

                        </div>

                    <?php else: ?>

                        <div class="lista-lancamentos">

                            <?php foreach ($ultimosLancamentos as $lancamento): ?>

                                <?php
                                $ehReceita = $lancamento["ds_tipo"] === "Receita";
                                $statusLancamento = $lancamento["ds_status"] ?? "";
                                ?>

                                <div class="lancamento-item">

                                    <div class="lancamento-icone <?= $ehReceita ? 'receita' : 'despesa' ?>">
                                        <i class="bi <?= $ehReceita ? 'bi-arrow-down-left' : 'bi-arrow-up-right' ?>"></i>
                                    </div>

                                    <div class="lancamento-dados">

                                        <strong>
                                            <?= escapar($lancamento["ds_descricao"]) ?>
                                        </strong>

                                        <span>
                                            <?= escapar($lancamento["nm_categoria"] ?? "Sem categoria") ?>
                                            •
                                            <?= formatarData($lancamento["dt_lancamento"]) ?>
                                        </span>

                                        <?php if ($statusLancamento === "Pendente"): ?>
                                            <small class="status-pendente">Pendente</small>
                                        <?php endif; ?>

                                    </div>

                                    <strong class="lancamento-valor <?= $ehReceita ? 'positivo' : 'negativo' ?>">

                                        <?= $ehReceita ? '+' : '-' ?>
                                        <?= formatarMoeda($lancamento["vl_lancamento"]) ?>

                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

                <!-- ========== - Orçamento - ========== -->

                <article class="painel-card orcamento-card">

                    <div class="painel-cabecalho">

                        <h2>
                            <i class="bi bi-pie-chart-fill"></i>
                            Orçamento
                        </h2>

                        <a href="orcamento.php" class="link-indisponivel">
                            Ver detalhes <i class="bi bi-arrow-right"></i>
                        </a>

                    </div>

                    <?php if ($erroOrcamentos): ?>

                        <div class="lista-vazia">

                            <i class="bi bi-exclamation-circle"></i>

                            <strong>
                                Não foi possível carregar os orçamentos.
                            </strong>

                        </div>

                    <?php elseif (empty($orcamentos)): ?>

                        <div class="orcamento-vazio">

                            <div class="orcamento-circulo">
                                <i class="bi bi-pie-chart"></i>
                            </div>

                            <div>
                                <strong>Nenhum orçamento cadastrado</strong>
                                <p>Seus orçamentos do mês aparecerão aqui.</p>
                            </div>

                        </div>

                    <?php else: ?>

                        <div class="dados-lista">

                            <?php foreach ($orcamentos as $orcamento): ?>

                                <?php

                                $limite = (float) $orcamento["vl_limite"];
                                $gasto = (float) $orcamento["total_gasto"];

                                $porcentagem = $limite > 0
                                    ? min(100, max(0, ($gasto / $limite) * 100))
                                    : 0;

                                $ultrapassou = $gasto > $limite;

                                ?>

                                <div class="mini-orcamento">

                                    <div class="mini-meta-topo">

                                        <strong>
                                            <?= escapar($orcamento["nm_categoria"]) ?>
                                        </strong>

                                        <span class="<?= $ultrapassou ? 'negativo' : '' ?>">
                                            <?= number_format($porcentagem, 0) ?>%
                                        </span>

                                    </div>

                                    <div class="mini-progresso <?= $ultrapassou ? 'ultrapassou' : '' ?>">
                                        <div style="width: <?= $porcentagem ?>%"></div>
                                    </div>

                                    <small>
                                        <?= formatarMoeda($gasto) ?>
                                        de
                                        <?= formatarMoeda($limite) ?>
                                    </small>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </article>

            </section>

            <!-- ========== - Contas Financeiras - ========== -->

            <section class="painel-card secao-contas">

                <div class="painel-cabecalho">

                    <div>

                        <h2>
                            <i class="bi bi-wallet2"></i>
                            Minhas contas
                        </h2>

                        <p class="subtitulo-painel">
                            Contas financeiras cadastradas no seu perfil.
                        </p>

                    </div>

                    <span class="contador-contas">

                        <?= $totalContas ?>

                        <?= $totalContas === 1 ? "conta" : "contas" ?>

                    </span>

                </div>

                <?php if ($erroContas): ?>

                    <div class="lista-vazia">

                        <i class="bi bi-exclamation-circle"></i>

                        <strong>
                            Não foi possível carregar suas contas.
                        </strong>

                    </div>

                <?php elseif (empty($contas)): ?>

                    <div class="lista-vazia">

                        <i class="bi bi-wallet"></i>

                        <strong>Nenhuma conta cadastrada</strong>

                        <p>
                            As contas financeiras aparecerão aqui.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="contas-grid">

                        <?php foreach ($contas as $conta): ?>

                            <?php
                            $cor = obterCorValida($conta["ds_cor"]);
                            ?>

                            <div class="conta-item">

                                <div
                                    class="conta-icone"
                                    style="background-color: <?= escapar($cor) ?>20; color: <?= escapar($cor) ?>;"
                                >
                                    <i class="bi bi-wallet2"></i>
                                </div>

                                <div class="conta-dados">

                                    <strong>
                                        <?= escapar($conta["nm_conta"]) ?>
                                    </strong>

                                    <span>
                                        <?= escapar($conta["ds_tipo"]) ?>
                                    </span>

                                </div>

                                <div class="conta-valor">

                                    <span>Saldo atual</span>

                                    <strong>
                                        <?= formatarMoeda($conta["saldo_atual"]) ?>
                                    </strong>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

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

</body>
</html>