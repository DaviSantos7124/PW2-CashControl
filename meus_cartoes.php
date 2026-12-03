<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

// ========== - Proteção de Dados - ========== \\

if (!isset($_SESSION["usuario_id"])) {
    header("Location: login.php");
    exit;
}

// ========== - Encerrar Sessãp - ========== \\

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

function redirecionarCartoes($mensagem, $tipo = "sucesso") {
    $_SESSION["cartoes_mensagem"] = $mensagem;
    $_SESSION["cartoes_tipo"] = $tipo;

    header("Location: meus_cartoes.php");
    exit;
}

function corCartaoValida($cor) {
    return preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$cor);
}

function nomeTipoCartao($tipo) {
    $tipos = [
        "Credito" => "Crédito",
        "Debito" => "Débito",
        "Multiplo" => "Crédito e débito"
    ];

    return $tipos[$tipo] ?? "Cartão";
}

// ========== - Processar Formulários - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $acao = $_POST["acao"] ?? "";

    // ========== - Cadastrar / Editar Cartão - ========== \\

    if ($acao === "cadastrar" || $acao === "editar") {

        $idCartao = (int)($_POST["id_cartao"] ?? 0);

        $nome = trim($_POST["nm_cartao"] ?? "");
        $tipo = $_POST["ds_tipo"] ?? "";
        $bandeira = trim($_POST["nm_bandeira"] ?? "");
        $ultimosDigitos = trim($_POST["nr_ultimos_digitos"] ?? "");

        $limiteTexto = str_replace(",", ".", $_POST["vl_limite"] ?? "");

        $fechamentoTexto = $_POST["nr_dia_fechamento"] ?? "";
        $vencimentoTexto = $_POST["nr_dia_vencimento"] ?? "";

        $cor = trim($_POST["ds_cor"] ?? "#168BFF");

        // ========== - Validar Tipo - ========== \\

        if (!in_array($tipo, ["Credito", "Debito", "Multiplo"], true)) {
            redirecionarCartoes("Selecione um tipo de cartão válido.", "erro");
        }

        // ========== - Validar Nome - ========== \\

        if ($nome === "" || strlen($nome) > 80) {
            redirecionarCartoes("Informe um nome válido para o cartão.", "erro");
        }

        // ========== - Validar Bandeira - ========== \\

        if (strlen($bandeira) > 40) {
            redirecionarCartoes("A bandeira informada é muito longa.", "erro");
        }

        // ========== - Validar Dígitos - ========== \\

        if (
            $ultimosDigitos !== "" &&
            !preg_match('/^[0-9]{4}$/', $ultimosDigitos)
        ) {
            redirecionarCartoes("Informe os quatro últimos dígitos do cartão.", "erro");
        }

        // ========== - Campos de Crédito - ========== \\

        $limite = null;
        $fechamento = null;
        $vencimento = null;

        if ($tipo === "Credito" || $tipo === "Multiplo") {

            if (
                $limiteTexto === "" ||
                !is_numeric($limiteTexto) ||
                (float)$limiteTexto < 0
            ) {
                redirecionarCartoes("Informe um limite válido.", "erro");
            }

            $fechamento = (int)$fechamentoTexto;
            $vencimento = (int)$vencimentoTexto;

            if ($fechamento < 1 || $fechamento > 31) {
                redirecionarCartoes(
                    "O dia de fechamento deve estar entre 1 e 31.",
                    "erro"
                );
            }

            if ($vencimento < 1 || $vencimento > 31) {
                redirecionarCartoes(
                    "O dia de vencimento deve estar entre 1 e 31.",
                    "erro"
                );
            }

            $limite = (float)$limiteTexto;
        }

        // ========== - Validar Cor - ========== \\

        if (!corCartaoValida($cor)) {
            $cor = "#168BFF";
        }

        // ========== - Cadastrar - ========== \\

        if ($acao === "cadastrar") {

            $sql = "
                INSERT INTO tb_cartoes (
                    nm_cartao,
                    ds_tipo,
                    nm_bandeira,
                    nr_ultimos_digitos,
                    vl_limite,
                    nr_dia_fechamento,
                    nr_dia_vencimento,
                    ds_cor,
                    id_usuario
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = $conexao->prepare($sql);

            if (!$stmt) {
                redirecionarCartoes(
                    "Não foi possível preparar o cadastro.",
                    "erro"
                );
            }

            $stmt->bind_param(
                "ssssdiisi",
                $nome,
                $tipo,
                $bandeira,
                $ultimosDigitos,
                $limite,
                $fechamento,
                $vencimento,
                $cor,
                $idUsuario
            );

            if ($stmt->execute()) {
                $stmt->close();

                redirecionarCartoes("Cartão cadastrado com sucesso!");
            }

            $erro = $stmt->errno;
            $stmt->close();

            redirecionarCartoes(
                $erro === 1062
                    ? "Este cartão já está cadastrado."
                    : "Não foi possível cadastrar o cartão.",
                "erro"
            );
        }

        // ========== - Editar - ========== \\

        if ($acao === "editar") {

            if ($idCartao <= 0) {
                redirecionarCartoes("Cartão inválido.", "erro");
            }

            $sql = "
                UPDATE tb_cartoes
                SET
                    nm_cartao = ?,
                    ds_tipo = ?,
                    nm_bandeira = ?,
                    nr_ultimos_digitos = ?,
                    vl_limite = ?,
                    nr_dia_fechamento = ?,
                    nr_dia_vencimento = ?,
                    ds_cor = ?
                WHERE cd_cartao = ?
                  AND id_usuario = ?
            ";

            $stmt = $conexao->prepare($sql);

            if (!$stmt) {
                redirecionarCartoes(
                    "Não foi possível preparar a edição.",
                    "erro"
                );
            }

            $stmt->bind_param(
                "ssssdiisii",
                $nome,
                $tipo,
                $bandeira,
                $ultimosDigitos,
                $limite,
                $fechamento,
                $vencimento,
                $cor,
                $idCartao,
                $idUsuario
            );

            if ($stmt->execute()) {
                $stmt->close();

                redirecionarCartoes("Cartão atualizado com sucesso!");
            }

            $stmt->close();

            redirecionarCartoes(
                "Não foi possível atualizar o cartão.",
                "erro"
            );
        }
    }

    // ========== - Excluir Cartão - ========== \\

    if ($acao === "excluir") {

        $idCartao = (int)($_POST["id_cartao"] ?? 0);

        if ($idCartao <= 0) {
            redirecionarCartoes("Cartão inválido.", "erro");
        }

        $sql = "
            DELETE FROM tb_cartoes
            WHERE cd_cartao = ?
              AND id_usuario = ?
        ";

        $stmt = $conexao->prepare($sql);

        if (!$stmt) {
            redirecionarCartoes(
                "Não foi possível preparar a exclusão.",
                "erro"
            );
        }

        $stmt->bind_param("ii", $idCartao, $idUsuario);

        if ($stmt->execute()) {

            $excluido = $stmt->affected_rows;
            $stmt->close();

            if ($excluido > 0) {
                redirecionarCartoes("Cartão excluído com sucesso!");
            }

            redirecionarCartoes("Cartão não encontrado.", "erro");
        }

        $stmt->close();

        redirecionarCartoes(
            "Não foi possível excluir o cartão.",
            "erro"
        );
    }
}

// ========== - Mensagens - ========== \\

$mensagem = $_SESSION["cartoes_mensagem"] ?? "";
$tipoMensagem = $_SESSION["cartoes_tipo"] ?? "sucesso";

unset($_SESSION["cartoes_mensagem"]);
unset($_SESSION["cartoes_tipo"]);

// ========== - Carregar Cartões - ========== \\

$cartoes = [];

$limiteTotal = 0;
$totalUtilizado = 0;
$totalCartoes = 0;

$erroCartoes = false;

try {

    $sql = "
        SELECT
            c.cd_cartao,
            c.nm_cartao,
            c.ds_tipo,
            c.nm_bandeira,
            c.nr_ultimos_digitos,
            c.vl_limite,
            c.nr_dia_fechamento,
            c.nr_dia_vencimento,
            c.ds_cor,
            c.ds_status,

            COALESCE(
                SUM(
                    CASE
                        WHEN c.ds_tipo IN ('Credito', 'Multiplo')
                         AND f.ds_status IN ('Aberta', 'Fechada', 'Atrasada')
                        THEN f.vl_total
                        ELSE 0
                    END
                ),
                0
            ) AS vl_utilizado

        FROM tb_cartoes c

        LEFT JOIN tb_faturas f
            ON f.id_cartao = c.cd_cartao

        WHERE c.id_usuario = ?

        GROUP BY
            c.cd_cartao,
            c.nm_cartao,
            c.ds_tipo,
            c.nm_bandeira,
            c.nr_ultimos_digitos,
            c.vl_limite,
            c.nr_dia_fechamento,
            c.nr_dia_vencimento,
            c.ds_cor,
            c.ds_status

        ORDER BY c.nm_cartao ASC
    ";

    $stmt = $conexao->prepare($sql);

    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta de cartões.");
    }

    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();

    $resultado = $stmt->get_result();

    while ($cartao = $resultado->fetch_assoc()) {

        $tipoCartao = $cartao["ds_tipo"];

        $ehCredito = in_array(
            $tipoCartao,
            ["Credito", "Multiplo"],
            true
        );

        $limite = $ehCredito
            ? (float)$cartao["vl_limite"]
            : 0;

        $utilizado = $ehCredito
            ? (float)$cartao["vl_utilizado"]
            : 0;

        $disponivel = max(0, $limite - $utilizado);

        $percentual = $limite > 0
            ? ($utilizado / $limite) * 100
            : 0;

        $cor = $cartao["ds_cor"] ?? "#168BFF";

        if (!corCartaoValida($cor)) {
            $cor = "#168BFF";
        }

        $cartao["ds_cor"] = $cor;
        $cartao["vl_limite"] = $limite;
        $cartao["vl_utilizado"] = $utilizado;
        $cartao["vl_disponivel"] = $disponivel;
        $cartao["percentual"] = min(100, max(0, $percentual));
        $cartao["eh_credito"] = $ehCredito;

        $cartoes[] = $cartao;

        if ($ehCredito) {
            $limiteTotal += $limite;
            $totalUtilizado += $utilizado;
        }
    }

    $stmt->close();

    $totalCartoes = count($cartoes);

} catch (Throwable $e) {
    $erroCartoes = true;
}

// ========== - Resumo - ========== \\

$totalDisponivel = max(0, $limiteTotal - $totalUtilizado);

$percentualGeral = $limiteTotal > 0
    ? min(100, ($totalUtilizado / $limiteTotal) * 100)
    : 0;

// ========== - Carregaar Faturas Recentes - ========== \\

$faturas = [];
$erroFaturas = false;

try {

    $sql = "
        SELECT
            f.cd_fatura,
            f.nr_mes,
            f.nr_ano,
            f.vl_total,
            f.dt_fechamento,
            f.dt_vencimento,
            f.ds_status,

            c.nm_cartao,
            c.nm_bandeira,
            c.nr_ultimos_digitos,
            c.ds_cor

        FROM tb_faturas f

        INNER JOIN tb_cartoes c
            ON c.cd_cartao = f.id_cartao

        WHERE c.id_usuario = ?
          AND c.ds_tipo IN ('Credito', 'Multiplo')

        ORDER BY
            f.nr_ano DESC,
            f.nr_mes DESC,
            f.dt_vencimento DESC

        LIMIT 6
    ";

    $stmt = $conexao->prepare($sql);

    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta de faturas.");
    }

    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();

    $resultado = $stmt->get_result();

    while ($fatura = $resultado->fetch_assoc()) {
        $faturas[] = $fatura;
    }

    $stmt->close();

} catch (Throwable $e) {
    $erroFaturas = true;
}

// ========== - Meses - ========== \\

$meses = [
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

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Meus Cartões | CashControl</title>

    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/meus_cartoes.css">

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

            <a href="meus_cartoes.php" class="menu-item ativo">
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
                <span>Meus Cartões</span>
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

                <strong>Meus Cartões</strong>

                <span>
                    Acompanhe sua vida financeira em um só lugar.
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
                    <h1>Meus cartões</h1>
                    <p>Gerencie seus cartões e acompanhe seus limites e faturas.</p>
                </div>

                <button class="botao-adicionar" type="button" onclick="abrirModal()">
                    <i class="bi bi-plus-lg"></i>
                    Novo cartão
                </button>

            </section>

            <!-- ========== - Mensagem - ========== -->

            <?php if ($mensagem !== ""): ?>

                <div class="mensagem <?= $tipoMensagem === "erro" ? "mensagem-erro" : "mensagem-sucesso" ?>">
                    <i class="bi <?= $tipoMensagem === "erro" ? "bi-exclamation-circle" : "bi-check-circle" ?>"></i>
                    <?= escapar($mensagem) ?>
                </div>

            <?php endif; ?>

            <!-- ========== - Indicadores - ========== -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-credit-card"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Limite total de crédito</span>
                        <strong>
                            <?= $erroCartoes ? "Indisponível" : formatarMoeda($limiteTotal) ?>
                        </strong>
                        <small><?= $totalCartoes ?> <?= $totalCartoes === 1 ? "cartão cadastrado" : "cartões cadastrados" ?></small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone vermelho">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Limite utilizado</span>
                        <strong>
                            <?= $erroCartoes ? "Indisponível" : formatarMoeda($totalUtilizado) ?>
                        </strong>
                        <small>Faturas não pagas</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-wallet2"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Limite disponível</span>
                        <strong>
                            <?= $erroCartoes ? "Indisponível" : formatarMoeda($totalDisponivel) ?>
                        </strong>
                        <small>Disponível para utilização</small>
                    </div>

                </article>

            </section>

            <!-- ========== - Cartões Cadastrados - ========== -->

            <section class="painel-card secao-cartoes">

                <div class="painel-cabecalho">

                    <div>
                        <h2>
                            <i class="bi bi-credit-card-2-front"></i>
                            Cartões cadastrados
                        </h2>

                        <p class="subtitulo-painel">
                            Visualize seus cartões e acompanhe os limites disponíveis.
                        </p>
                    </div>

                    <span class="contador-contas">
                        <?= $totalCartoes ?> <?= $totalCartoes === 1 ? "cartão" : "cartões" ?>
                    </span>

                </div>

                <?php if ($erroCartoes): ?>

                    <div class="lista-vazia">
                        <i class="bi bi-exclamation-circle"></i>
                        <strong>Não foi possível carregar seus cartões.</strong>
                        <p>Verifique a conexão com o banco de dados.</p>
                    </div>

                <?php elseif (empty($cartoes)): ?>

                    <div class="lista-vazia">

                        <i class="bi bi-credit-card"></i>

                        <strong>Nenhum cartão cadastrado</strong>

                        <p>Cadastre seu primeiro cartão para acompanhar seus limites e faturas.</p>

                        <button class="botao-adicionar" type="button" onclick="abrirModal()">
                            <i class="bi bi-plus-lg"></i>
                            Cadastrar cartão
                        </button>

                    </div>

                <?php else: ?>

                    <div class="cartoes-grid">

                        <?php foreach ($cartoes as $cartao): ?>

                            <?php

                            $percentual = $cartao["percentual"];

                            $classeProgresso = "normal";

                            if ($percentual >= 90) {
                                $classeProgresso = "alto";
                            } elseif ($percentual >= 70) {
                                $classeProgresso = "atencao";
                            }

                            $ehCredito = $cartao["eh_credito"];

                            $dadosEdicao = [
                                "id" => (int)$cartao["cd_cartao"],
                                "nome" => $cartao["nm_cartao"],
                                "tipo" => $cartao["ds_tipo"],
                                "bandeira" => $cartao["nm_bandeira"],
                                "digitos" => $cartao["nr_ultimos_digitos"],
                                "limite" => $cartao["vl_limite"],
                                "fechamento" => $cartao["nr_dia_fechamento"],
                                "vencimento" => $cartao["nr_dia_vencimento"],
                                "cor" => $cartao["ds_cor"]
                            ];

                            ?>

                            <article class="cartao-item">

                                <!-- ========== - Cartão Visual - ========== -->

                                <div
                                    class="cartao-visual"
                                    style="--cor-cartao: <?= escapar($cartao["ds_cor"]) ?>;"
                                >

                                    <div class="cartao-visual-topo">

                                        <span>
                                            <?= escapar($cartao["nm_cartao"]) ?>
                                        </span>

                                        <i class="bi bi-wifi"></i>

                                    </div>

                                    <div class="cartao-chip">
                                        <i class="bi bi-cpu"></i>
                                    </div>

                                    <div class="cartao-numero">
                                        •••• &nbsp; •••• &nbsp; •••• &nbsp;
                                        <?= escapar($cartao["nr_ultimos_digitos"] ?: "0000") ?>
                                    </div>

                                    <div class="cartao-visual-rodape">

                                        <div>
                                            <small>Bandeira</small>
                                            <strong><?= escapar($cartao["nm_bandeira"] ?: "Cartão") ?></strong>
                                        </div>

                                        <i class="bi bi-credit-card-2-front"></i>

                                    </div>

                                </div>

                                <!-- ========== - Informações - ========== -->

                                <div class="cartao-informacoes">

                                    <div class="cartao-titulo">

                                        <div>
                                            <strong><?= escapar($cartao["nm_cartao"]) ?></strong>

                                            <span class="status-cartao">
                                                <span></span>
                                                <?= escapar($cartao["ds_status"]) ?>
                                            </span>

                                            <span style="
                                                display: inline-block;
                                                margin-top: 6px;
                                                padding: 4px 9px;
                                                border-radius: 20px;
                                                background: #EAF2FF;
                                                color: #1455B8;
                                                font-size: 11px;
                                                font-weight: 700;
                                            ">
                                                <?= escapar(nomeTipoCartao($cartao["ds_tipo"])) ?>
                                            </span>
                                        </div>

                                        <div class="cartao-acoes">

                                            <button
                                                type="button"
                                                class="botao-acao"
                                                title="Editar cartão"
                                                onclick='editarCartao(<?= escapar(json_encode($dadosEdicao, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)'
                                            >
                                                <i class="bi bi-pencil"></i>
                                            </button>

                                            <form method="POST" onsubmit="return confirmarExclusao();">

                                                <input type="hidden" name="acao" value="excluir">

                                                <input
                                                    type="hidden"
                                                    name="id_cartao"
                                                    value="<?= (int)$cartao["cd_cartao"] ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="botao-acao excluir"
                                                    title="Excluir cartão"
                                                >
                                                    <i class="bi bi-trash3"></i>
                                                </button>

                                            </form>

                                        </div>

                                    </div>

                                    <?php if ($ehCredito): ?>

                                        <div class="limite-dados">

                                            <div>
                                                <span>Utilizado</span>
                                                <strong><?= formatarMoeda($cartao["vl_utilizado"]) ?></strong>
                                            </div>

                                            <div class="limite-total">
                                                <span>Limite total</span>
                                                <strong><?= formatarMoeda($cartao["vl_limite"]) ?></strong>
                                            </div>

                                        </div>

                                        <div class="barra-limite">
                                            <div
                                                class="barra-preenchida <?= $classeProgresso ?>"
                                                style="width: <?= number_format($percentual, 2, '.', '') ?>%;"
                                            ></div>
                                        </div>

                                        <div class="limite-rodape">

                                            <span>
                                                <?= number_format($percentual, 1, ",", ".") ?>% utilizado
                                            </span>

                                            <strong>
                                                <?= formatarMoeda($cartao["vl_disponivel"]) ?> disponível
                                            </strong>

                                        </div>

                                        <div class="cartao-datas">

                                            <div>
                                                <i class="bi bi-calendar-event"></i>
                                                <span>
                                                    Fechamento:
                                                    <strong>dia <?= (int)$cartao["nr_dia_fechamento"] ?></strong>
                                                </span>
                                            </div>

                                            <div>
                                                <i class="bi bi-calendar-check"></i>
                                                <span>
                                                    Vencimento:
                                                    <strong>dia <?= (int)$cartao["nr_dia_vencimento"] ?></strong>
                                                </span>
                                            </div>

                                        </div>

                                    <?php else: ?>

                                        <div style="
                                            margin-top: 18px;
                                            padding: 15px;
                                            border-radius: 10px;
                                            background: #F1F5FC;
                                            color: #536B91;
                                            font-size: 13px;
                                        ">
                                            <i class="bi bi-info-circle"></i>
                                            Cartão utilizado para pagamentos na função débito.
                                        </div>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- ========== - Faturas Recentes - ========== -->

            <section class="painel-card secao-faturas">

                <div class="painel-cabecalho">

                    <div>
                        <h2>
                            <i class="bi bi-receipt"></i>
                            Faturas recentes
                        </h2>

                        <p class="subtitulo-painel">
                            Acompanhe os valores e vencimentos dos seus cartões de crédito.
                        </p>
                    </div>

                </div>

                <?php if ($erroFaturas): ?>

                    <div class="lista-vazia">
                        <i class="bi bi-exclamation-circle"></i>
                        <strong>Não foi possível carregar suas faturas.</strong>
                        <p>Verifique a conexão com o banco de dados.</p>
                    </div>

                <?php elseif (empty($faturas)): ?>

                    <div class="lista-vazia">
                        <i class="bi bi-receipt"></i>
                        <strong>Nenhuma fatura encontrada</strong>
                        <p>As faturas dos seus cartões de crédito aparecerão aqui.</p>
                    </div>

                <?php else: ?>

                    <div class="tabela-container">

                        <table class="tabela-faturas">

                            <thead>
                                <tr>
                                    <th>Cartão</th>
                                    <th>Referência</th>
                                    <th>Fechamento</th>
                                    <th>Vencimento</th>
                                    <th>Valor</th>
                                    <th>Status</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($faturas as $fatura): ?>

                                    <?php

                                    $mesFatura = (int)$fatura["nr_mes"];
                                    $nomeMes = $meses[$mesFatura] ?? "Mês";

                                    $corFatura = $fatura["ds_cor"] ?? "#168BFF";

                                    if (!corCartaoValida($corFatura)) {
                                        $corFatura = "#168BFF";
                                    }

                                    $statusClasse = strtolower($fatura["ds_status"]);

                                    ?>

                                    <tr>

                                        <td>
                                            <div class="fatura-cartao">

                                                <span
                                                    class="fatura-cor"
                                                    style="background: <?= escapar($corFatura) ?>;"
                                                ></span>

                                                <div>
                                                    <strong><?= escapar($fatura["nm_cartao"]) ?></strong>

                                                    <small>
                                                        <?= escapar($fatura["nm_bandeira"] ?: "Cartão") ?>
                                                        •••• <?= escapar($fatura["nr_ultimos_digitos"] ?: "0000") ?>
                                                    </small>
                                                </div>

                                            </div>
                                        </td>

                                        <td>
                                            <?= escapar($nomeMes) ?>/<?= (int)$fatura["nr_ano"] ?>
                                        </td>

                                        <td>
                                            <?= date("d/m/Y", strtotime($fatura["dt_fechamento"])) ?>
                                        </td>

                                        <td>
                                            <?= date("d/m/Y", strtotime($fatura["dt_vencimento"])) ?>
                                        </td>

                                        <td class="valor-fatura">
                                            <?= formatarMoeda($fatura["vl_total"]) ?>
                                        </td>

                                        <td>
                                            <span class="status-fatura <?= escapar($statusClasse) ?>">
                                                <?= escapar($fatura["ds_status"]) ?>
                                            </span>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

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

<!-- ========== - Modal de Cartão - ========== -->

<div class="modal-overlay" id="modalCartao">

    <div class="modal-conteudo">

        <div class="modal-cabecalho">

            <div>
                <span class="modal-subtitulo">GERENCIAMENTO</span>
                <h2 id="tituloModal">Novo cartão</h2>
                <p>Preencha os dados do seu cartão.</p>
            </div>

            <button type="button" class="fechar-modal" onclick="fecharModal()">
                <i class="bi bi-x-lg"></i>
            </button>

        </div>

        <form method="POST" id="formCartao">

            <input type="hidden" name="acao" id="acaoFormulario" value="cadastrar">
            <input type="hidden" name="id_cartao" id="idCartao">

            <!-- ========== - Nome - ========== -->

            <div class="campo">

                <label for="nomeCartao">Nome do cartão</label>

                <input
                    type="text"
                    name="nm_cartao"
                    id="nomeCartao"
                    maxlength="80"
                    placeholder="Ex.: Cartão principal"
                    required
                >

            </div>

            <!-- ========== - Tipo do Cartão - ========== -->

            <div class="campo">

                <label for="tipoCartao">Tipo de cartão</label>

                <select
                    name="ds_tipo"
                    id="tipoCartao"
                    required
                    onchange="atualizarCamposCredito()"
                >

                    <option value="Credito">Crédito</option>
                    <option value="Debito">Débito</option>
                    <option value="Multiplo">Crédito e débito</option>

                </select>

            </div>

            <!-- ========== - Bandeira e Dígitos - ========== -->

            <div class="campos-duplos">

                <div class="campo">

                    <label for="bandeira">Bandeira</label>

                    <select name="nm_bandeira" id="bandeira">

                        <option value="">Selecione</option>
                        <option value="Visa">Visa</option>
                        <option value="Mastercard">Mastercard</option>
                        <option value="Elo">Elo</option>
                        <option value="American Express">American Express</option>
                        <option value="Hipercard">Hipercard</option>
                        <option value="Outra">Outra</option>

                    </select>

                </div>

                <div class="campo">

                    <label for="ultimosDigitos">Últimos 4 dígitos</label>

                    <input
                        type="text"
                        name="nr_ultimos_digitos"
                        id="ultimosDigitos"
                        maxlength="4"
                        pattern="[0-9]{4}"
                        inputmode="numeric"
                        placeholder="0000"
                    >

                </div>

            </div>

            <!-- ========== - Campos Exclusivos de Crédito - ========== -->

            <div id="camposCredito">

                <div class="campo">

                    <label for="limiteCartao">Limite do cartão</label>

                    <div class="campo-moeda">
                        <span>R$</span>

                        <input
                            type="number"
                            name="vl_limite"
                            id="limiteCartao"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                        >
                    </div>

                </div>

                <div class="campos-duplos">

                    <div class="campo">

                        <label for="fechamento">Dia de fechamento</label>

                        <input
                            type="number"
                            name="nr_dia_fechamento"
                            id="fechamento"
                            min="1"
                            max="31"
                            placeholder="Ex.: 10"
                        >

                    </div>

                    <div class="campo">

                        <label for="vencimento">Dia de vencimento</label>

                        <input
                            type="number"
                            name="nr_dia_vencimento"
                            id="vencimento"
                            min="1"
                            max="31"
                            placeholder="Ex.: 17"
                        >

                    </div>

                </div>

            </div>

            <!-- ========== - Cor - ========== -->

            <div class="campo">

                <label for="corCartao">Cor do cartão</label>

                <div class="campo-cor">

                    <input
                        type="color"
                        name="ds_cor"
                        id="corCartao"
                        value="#168BFF"
                    >

                    <span>Escolha uma cor para identificar seu cartão.</span>

                </div>

            </div>

            <!-- ========== - Ações - ========== -->

            <div class="modal-acoes">

                <button type="button" class="botao-cancelar" onclick="fecharModal()">
                    Cancelar
                </button>

                <button type="submit" class="botao-adicionar">
                    <i class="bi bi-check-lg"></i>
                    <span id="textoBotaoSalvar">Salvar cartão</span>
                </button>

            </div>

        </form>

    </div>

</div>

<script>

// ========== - Elementos - ========== \\

const modalCartao = document.getElementById("modalCartao");

const tipoCartao = document.getElementById("tipoCartao");

const camposCredito = document.getElementById("camposCredito");

const limiteCartao = document.getElementById("limiteCartao");

const fechamento = document.getElementById("fechamento");

const vencimento = document.getElementById("vencimento");

// ========== - Mostrar / Esconder Campos de Crédito - ========== \\

function atualizarCamposCredito() {

    const tipo = tipoCartao.value;

    const possuiCredito =
        tipo === "Credito" ||
        tipo === "Multiplo";

    camposCredito.style.display = possuiCredito ? "block" : "none";

    limiteCartao.required = possuiCredito;
    fechamento.required = possuiCredito;
    vencimento.required = possuiCredito;

    limiteCartao.disabled = !possuiCredito;
    fechamento.disabled = !possuiCredito;
    vencimento.disabled = !possuiCredito;

}

// ========== - Abrir Modal - ========== \\

function abrirModal() {

    document.getElementById("formCartao").reset();

    document.getElementById("acaoFormulario").value = "cadastrar";
    document.getElementById("idCartao").value = "";

    document.getElementById("tituloModal").textContent = "Novo cartão";

    document.getElementById("textoBotaoSalvar").textContent = "Salvar cartão";

    document.getElementById("corCartao").value = "#168BFF";

    tipoCartao.value = "Credito";

    atualizarCamposCredito();

    modalCartao.classList.add("ativo");

    document.body.classList.add("modal-aberto");

}

// ========== - Fechar Modal - ========== \\

function fecharModal() {

    modalCartao.classList.remove("ativo");

    document.body.classList.remove("modal-aberto");

}

// ========== - Editar Cartão - ========== \\

function editarCartao(cartao) {

    document.getElementById("acaoFormulario").value = "editar";

    document.getElementById("idCartao").value = cartao.id;

    document.getElementById("nomeCartao").value = cartao.nome;

    tipoCartao.value = cartao.tipo || "Credito";

    document.getElementById("bandeira").value = cartao.bandeira || "";

    document.getElementById("ultimosDigitos").value = cartao.digitos || "";

    document.getElementById("corCartao").value = cartao.cor || "#168BFF";

    atualizarCamposCredito();

    if (cartao.tipo === "Credito" || cartao.tipo === "Multiplo") {

        limiteCartao.value = cartao.limite ?? "";

        fechamento.value = cartao.fechamento ?? "";

        vencimento.value = cartao.vencimento ?? "";

    } else {

        limiteCartao.value = "";

        fechamento.value = "";

        vencimento.value = "";

    }

    document.getElementById("tituloModal").textContent = "Editar cartão";

    document.getElementById("textoBotaoSalvar").textContent = "Salvar alterações";

    modalCartao.classList.add("ativo");

    document.body.classList.add("modal-aberto");

}

// ========== - Fechar Modal ao Clicar Fora - ========== \\

modalCartao.addEventListener("click", function(event) {

    if (event.target === modalCartao) {
        fecharModal();
    }

});

// ========== - Fechar Modal com ESC - ========== \\

document.addEventListener("keydown", function(event) {

    if (event.key === "Escape") {
        fecharModal();
    }

});

// ========== - Confirmar Exclusão - ========== \\

function confirmarExclusao() {

    return confirm("Tem certeza de que deseja excluir este cartão?");

}

// ========== - Inicialização - ========== \\

atualizarCamposCredito();

</script>

</body>
</html>