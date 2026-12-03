<?php

session_start();

require_once __DIR__ . '/includes/conexao.php';

// ========== - Proteção de Dados - ========== \\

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
$nomeUsuario = $_SESSION["usuario_nome"] ?? "Usuário";
$loginUsuario = $_SESSION["usuario_login"] ?? "usuario";

// ========== - Configurações - ========== \\

if (empty($_SESSION["token_metas"])) {
    $_SESSION["token_metas"] = bin2hex(random_bytes(32));
}

$token = $_SESSION["token_metas"];

$mensagem = "";
$tipoMensagem = "";

// ========== - Funções - ========== \\

function formatarMoeda($valor)
{
    return "R$ " . number_format((float) $valor, 2, ",", ".");
}

function escapar($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function redirecionarMetas()
{
    header("Location: metas.php");
    exit;
}

function validarToken()
{
    return isset($_POST["token"])
        && isset($_SESSION["token_metas"])
        && hash_equals($_SESSION["token_metas"], $_POST["token"]);
}

// ========== - Processar Formulários - ========== \\

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!validarToken()) {
        $_SESSION["flash_metas"] = [
            "tipo" => "erro",
            "mensagem" => "Não foi possível validar a solicitação. Tente novamente."
        ];

        redirecionarMetas();
    }

    $acao = $_POST["acao"] ?? "";

    try {

        // ========== - Cadastrar Meta - ========== \\

        if ($acao === "cadastrar") {

            $nome = trim($_POST["nome"] ?? "");
            $descricao = trim($_POST["descricao"] ?? "");
            $objetivo = str_replace(",", ".", $_POST["objetivo"] ?? "");
            $dataInicio = $_POST["data_inicio"] ?? "";
            $dataLimite = $_POST["data_limite"] ?? "";

            if ($nome === "" || strlen($nome) > 100) {
                throw new Exception("Informe um nome válido para a meta.");
            }

            if (strlen($descricao) > 255) {
                throw new Exception("A descrição deve ter no máximo 255 caracteres.");
            }

            if (!is_numeric($objetivo) || (float) $objetivo <= 0) {
                throw new Exception("Informe um valor de objetivo maior que zero.");
            }

            $objetivo = (float) $objetivo;

            if ($dataInicio === "") {
                throw new Exception("Informe a data de início da meta.");
            }

            $inicio = DateTime::createFromFormat("Y-m-d", $dataInicio);

            if (!$inicio || $inicio->format("Y-m-d") !== $dataInicio) {
                throw new Exception("A data de início é inválida.");
            }

            if ($dataLimite !== "") {

                $limite = DateTime::createFromFormat("Y-m-d", $dataLimite);

                if (!$limite || $limite->format("Y-m-d") !== $dataLimite) {
                    throw new Exception("A data limite é inválida.");
                }

                if ($dataLimite < $dataInicio) {
                    throw new Exception("A data limite não pode ser anterior à data de início.");
                }

            } else {
                $dataLimite = null;
            }

            $sql = "
                INSERT INTO tb_metas (
                    id_usuario,
                    nm_meta,
                    ds_descricao,
                    vl_objetivo,
                    vl_atual,
                    dt_inicio,
                    dt_limite,
                    ds_status
                ) VALUES (?, ?, ?, ?, 0, ?, ?, 'Ativa')
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param(
                "issdss",
                $idUsuario,
                $nome,
                $descricao,
                $objetivo,
                $dataInicio,
                $dataLimite
            );

            $stmt->execute();
            $stmt->close();

            $_SESSION["flash_metas"] = [
                "tipo" => "sucesso",
                "mensagem" => "Meta cadastrada com sucesso!"
            ];

            redirecionarMetas();
        }

        // ========== - Registrar Depósito ou Retirada - ========== \\

        if ($acao === "movimentar") {

            $idMeta = (int) ($_POST["id_meta"] ?? 0);
            $tipo = $_POST["tipo_movimentacao"] ?? "";
            $valor = str_replace(",", ".", $_POST["valor"] ?? "");
            $dataMovimentacao = $_POST["data_movimentacao"] ?? "";
            $descricaoMovimentacao = trim($_POST["descricao_movimentacao"] ?? "");

            if ($idMeta <= 0) {
                throw new Exception("Meta inválida.");
            }

            if (!in_array($tipo, ["Deposito", "Retirada"], true)) {
                throw new Exception("Tipo de movimentação inválido.");
            }

            if (!is_numeric($valor) || (float) $valor <= 0) {
                throw new Exception("Informe um valor maior que zero.");
            }

            $valor = (float) $valor;

            if (strlen($descricaoMovimentacao) > 200) {
                throw new Exception("A descrição deve ter no máximo 200 caracteres.");
            }

            $data = DateTime::createFromFormat("Y-m-d", $dataMovimentacao);

            if (
                !$data ||
                $data->format("Y-m-d") !== $dataMovimentacao
            ) {
                throw new Exception("Informe uma data válida.");
            }

            $conexao->begin_transaction();

            // ========== - Bloquear a Meta Durante a Movimentação - ========== \\

            $sql = "
                SELECT
                    vl_atual,
                    vl_objetivo
                FROM tb_metas
                WHERE cd_meta = ?
                AND id_usuario = ?
                FOR UPDATE
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param("ii", $idMeta, $idUsuario);
            $stmt->execute();

            $meta = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$meta) {
                throw new Exception("Meta não encontrada.");
            }

            $saldoAtual = (float) $meta["vl_atual"];

            if ($tipo === "Retirada" && $valor > $saldoAtual) {
                throw new Exception("A retirada não pode ser maior que o valor acumulado na meta.");
            }

            if ($tipo === "Deposito") {
                $novoSaldo = $saldoAtual + $valor;
            } else {
                $novoSaldo = $saldoAtual - $valor;
            }

            $status = $novoSaldo >= (float) $meta["vl_objetivo"]
                ? "Concluída"
                : "Ativa";

            // ========== - Registrar Movimentação - ========== \\

            $sql = "
                INSERT INTO tb_meta_movimentacoes (
                    id_meta,
                    ds_tipo,
                    vl_movimentacao,
                    dt_movimentacao,
                    ds_descricao
                ) VALUES (?, ?, ?, ?, ?)
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param(
                "isdss",
                $idMeta,
                $tipo,
                $valor,
                $dataMovimentacao,
                $descricaoMovimentacao
            );

            $stmt->execute();
            $stmt->close();

            // ========== - Atualizar Valor Acumulado e Status - ========== \\

            $sql = "
                UPDATE tb_metas
                SET
                    vl_atual = ?,
                    ds_status = ?
                WHERE cd_meta = ?
                AND id_usuario = ?
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param(
                "dsii",
                $novoSaldo,
                $status,
                $idMeta,
                $idUsuario
            );

            $stmt->execute();
            $stmt->close();

            $conexao->commit();

            $_SESSION["flash_metas"] = [
                "tipo" => "sucesso",
                "mensagem" => $tipo === "Deposito"
                    ? "Depósito registrado com sucesso!"
                    : "Retirada registrada com sucesso!"
            ];

            redirecionarMetas();
        }

        // ========== - Excluir Meta - ========== \\

        if ($acao === "excluir") {

            $idMeta = (int) ($_POST["id_meta"] ?? 0);

            if ($idMeta <= 0) {
                throw new Exception("Meta inválida.");
            }

            $sql = "
                DELETE FROM tb_metas
                WHERE cd_meta = ?
                AND id_usuario = ?
            ";

            $stmt = $conexao->prepare($sql);
            $stmt->bind_param("ii", $idMeta, $idUsuario);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                $stmt->close();
                throw new Exception("Meta não encontrada.");
            }

            $stmt->close();

            $_SESSION["flash_metas"] = [
                "tipo" => "sucesso",
                "mensagem" => "Meta excluída com sucesso!"
            ];

            redirecionarMetas();
        }

    } catch (Throwable $e) {

        try {
            $conexao->rollback();
        } catch (Throwable $erroRollback) {
            // Não há transação ativa.
        }

        $_SESSION["flash_metas"] = [
            "tipo" => "erro",
            "mensagem" => $e instanceof mysqli_sql_exception
                ? "Não foi possível concluir a operação. Verifique os dados e tente novamente."
                : $e->getMessage()
        ];

        redirecionarMetas();
    }
}

// ========== - Mensagens - ========== \\

if (isset($_SESSION["flash_metas"])) {
    $mensagem = $_SESSION["flash_metas"]["mensagem"];
    $tipoMensagem = $_SESSION["flash_metas"]["tipo"];

    unset($_SESSION["flash_metas"]);
}

// ========== - Carregar Metas - ========== \\

$metas = [];
$totalMetas = 0;
$totalAcumulado = 0;
$totalObjetivos = 0;
$metasConcluidas = 0;
$erroMetas = false;

try {

    $sql = "
        SELECT
            cd_meta,
            nm_meta,
            ds_descricao,
            vl_objetivo,
            vl_atual,
            dt_inicio,
            dt_limite,
            ds_status
        FROM tb_metas
        WHERE id_usuario = ?
        ORDER BY
            CASE
                WHEN ds_status = 'Ativa' THEN 0
                ELSE 1
            END,
            dt_limite ASC,
            cd_meta DESC
    ";

    $stmt = $conexao->prepare($sql);
    $stmt->bind_param("i", $idUsuario);
    $stmt->execute();

    $resultado = $stmt->get_result();

    while ($meta = $resultado->fetch_assoc()) {

        $objetivo = (float) $meta["vl_objetivo"];
        $atual = (float) $meta["vl_atual"];

        $meta["percentual"] = $objetivo > 0
            ? min(100, ($atual / $objetivo) * 100)
            : 0;

        $meta["restante"] = max(0, $objetivo - $atual);

        $metas[] = $meta;

        $totalAcumulado += $atual;
        $totalObjetivos += $objetivo;

        if ($meta["ds_status"] === "Concluída") {
            $metasConcluidas++;
        }
    }

    $totalMetas = count($metas);

    $stmt->close();

} catch (Throwable $e) {
    $erroMetas = true;
}

?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Metas | CashControl</title>

    <link rel="stylesheet" href="css/metas.css">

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

            <a href="metas.php" class="menu-item ativo">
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

    <!-- ========== - Conteúdo Principal - ========== -->

    <main class="conteudo">

        <!-- ========== - Barra Superior - ========== -->

        <header class="topbar">

            <div class="topbar-titulo">
                <strong>Metas financeiras</strong>
                <span>Organize seus objetivos e acompanhe suas conquistas.</span>
            </div>

            <div class="topbar-acoes">

                <div class="topbar-data">
                    <i class="bi bi-calendar3"></i>
                    <span><?= date("d/m/Y") ?></span>
                </div>

                <button class="botao-notificacao" type="button" aria-label="Notificações">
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

        <div class="conteudo-interno">

            <!-- ========== - Saudação - ========== -->

            <section class="boas-vindas">

                <div>
                    <h1>Minhas metas</h1>
                    <p>Defina objetivos, guarde dinheiro e acompanhe seu progresso.</p>
                </div>

            </section>

            <!-- ========== - Mensagem - ========== -->

            <?php if ($mensagem !== ""): ?>

                <div class="mensagem <?= escapar($tipoMensagem) ?>">
                    <i class="bi <?= $tipoMensagem === "sucesso" ? "bi-check-circle-fill" : "bi-exclamation-circle-fill" ?>"></i>
                    <span><?= escapar($mensagem) ?></span>
                </div>

            <?php endif; ?>

            <!-- ========== - Indicadores - ========== -->

            <section class="indicadores">

                <article class="indicador-card">

                    <div class="indicador-icone azul">
                        <i class="bi bi-bullseye"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Total de metas</span>
                        <strong><?= $erroMetas ? "—" : $totalMetas ?></strong>
                        <small>Objetivos cadastrados</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone verde">
                        <i class="bi bi-piggy-bank"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Valor acumulado</span>
                        <strong><?= $erroMetas ? "—" : formatarMoeda($totalAcumulado) ?></strong>
                        <small>Somatório das suas metas</small>
                    </div>

                </article>

                <article class="indicador-card">

                    <div class="indicador-icone roxo">
                        <i class="bi bi-trophy"></i>
                    </div>

                    <div class="indicador-info">
                        <span>Metas concluídas</span>
                        <strong><?= $erroMetas ? "—" : $metasConcluidas ?></strong>
                        <small>Objetivos alcançados</small>
                    </div>

                </article>

            </section>

            <!-- ========== - Cadastrar Meta - ========== -->

            <section class="painel-card cadastro-card">

                <div class="painel-cabecalho">

                    <div>
                        <h2>
                            <i class="bi bi-plus-circle"></i>
                            Criar nova meta
                        </h2>

                        <p class="subtitulo-painel">
                            Cadastre um objetivo para começar a acompanhar sua evolução.
                        </p>
                    </div>

                </div>

                <form method="POST" class="formulario-meta">

                    <input type="hidden" name="token" value="<?= escapar($token) ?>">
                    <input type="hidden" name="acao" value="cadastrar">

                    <div class="campo campo-nome">
                        <label for="nome">Nome da meta</label>
                        <input
                            type="text"
                            id="nome"
                            name="nome"
                            maxlength="100"
                            placeholder="Ex.: Comprar um notebook"
                            required
                        >
                    </div>

                    <div class="campo campo-objetivo">
                        <label for="objetivo">Valor desejado</label>

                        <div class="campo-moeda">
                            <span>R$</span>
                            <input
                                type="number"
                                id="objetivo"
                                name="objetivo"
                                min="0.01"
                                step="0.01"
                                placeholder="0,00"
                                required
                            >
                        </div>
                    </div>

                    <div class="campo campo-descricao">
                        <label for="descricao">Descrição</label>
                        <input
                            type="text"
                            id="descricao"
                            name="descricao"
                            maxlength="255"
                            placeholder="Descreva seu objetivo (opcional)"
                        >
                    </div>

                    <div class="campo">
                        <label for="data_inicio">Data de início</label>
                        <input
                            type="date"
                            id="data_inicio"
                            name="data_inicio"
                            value="<?= date("Y-m-d") ?>"
                            required
                        >
                    </div>

                    <div class="campo">
                        <label for="data_limite">Data limite</label>
                        <input
                            type="date"
                            id="data_limite"
                            name="data_limite"
                        >
                    </div>

                    <div class="campo campo-botao">
                        <button type="submit" class="botao-principal">
                            <i class="bi bi-plus-lg"></i>
                            Criar meta
                        </button>
                    </div>

                </form>

            </section>

            <!-- ========== - Lista de Metas - ========== -->

            <section class="secao-metas">

                <div class="secao-titulo">

                    <div>
                        <h2>Seus objetivos</h2>
                        <p>Acompanhe quanto falta para alcançar cada meta.</p>
                    </div>

                    <span class="contador-metas">
                        <?= $totalMetas ?> <?= $totalMetas === 1 ? "meta" : "metas" ?>
                    </span>

                </div>

                <?php if ($erroMetas): ?>

                    <div class="estado-vazio">
                        <i class="bi bi-exclamation-circle"></i>
                        <strong>Não foi possível carregar suas metas.</strong>
                        <p>Verifique a conexão com o banco de dados.</p>
                    </div>

                <?php elseif (empty($metas)): ?>

                    <div class="estado-vazio">
                        <div class="vazio-icone">
                            <i class="bi bi-bullseye"></i>
                        </div>

                        <strong>Você ainda não possui metas</strong>

                        <p>
                            Crie sua primeira meta e comece a organizar seus objetivos financeiros.
                        </p>
                    </div>

                <?php else: ?>

                    <div class="metas-grid">

                        <?php foreach ($metas as $meta): ?>

                            <?php

                            $percentual = (float) $meta["percentual"];

                            $concluida = $meta["ds_status"] === "Concluída";

                            $dataLimiteFormatada = !empty($meta["dt_limite"])
                                ? date("d/m/Y", strtotime($meta["dt_limite"]))
                                : "Sem prazo definido";

                            ?>

                            <article class="meta-card">

                                <div class="meta-topo">

                                    <div class="meta-icone <?= $concluida ? "concluida" : "" ?>">
                                        <i class="bi <?= $concluida ? "bi-trophy-fill" : "bi-flag-fill" ?>"></i>
                                    </div>

                                    <div class="meta-acoes">

                                        <span class="status-meta <?= $concluida ? "concluida" : "ativa" ?>">
                                            <?= escapar($meta["ds_status"]) ?>
                                        </span>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Tem certeza que deseja excluir esta meta? Todas as movimentações dela também serão excluídas.');"
                                        >
                                            <input type="hidden" name="token" value="<?= escapar($token) ?>">
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id_meta" value="<?= (int) $meta["cd_meta"] ?>">

                                            <button type="submit" class="botao-excluir" title="Excluir meta">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>

                                    </div>

                                </div>

                                <div class="meta-informacoes">

                                    <h3><?= escapar($meta["nm_meta"]) ?></h3>

                                    <p>
                                        <?= $meta["ds_descricao"] !== ""
                                            ? escapar($meta["ds_descricao"])
                                            : "Sem descrição cadastrada." ?>
                                    </p>

                                </div>

                                <div class="meta-valores">

                                    <div>
                                        <span>Valor acumulado</span>
                                        <strong class="valor-atual">
                                            <?= formatarMoeda($meta["vl_atual"]) ?>
                                        </strong>
                                    </div>

                                    <div class="valor-direita">
                                        <span>Objetivo</span>
                                        <strong>
                                            <?= formatarMoeda($meta["vl_objetivo"]) ?>
                                        </strong>
                                    </div>

                                </div>

                                <div class="progresso-informacoes">

                                    <span>Progresso</span>
                                    <strong><?= number_format($percentual, 1, ",", ".") ?>%</strong>

                                </div>

                                <div class="barra-progresso">
                                    <div
                                        class="progresso-preenchido <?= $concluida ? "concluida" : "" ?>"
                                        style="width: <?= number_format($percentual, 2, ".", "") ?>%;"
                                    ></div>
                                </div>

                                <div class="meta-rodape">

                                    <span>
                                        <i class="bi bi-calendar-event"></i>
                                        <?= escapar($dataLimiteFormatada) ?>
                                    </span>

                                    <?php if ($concluida): ?>

                                        <span class="texto-concluido">
                                            <i class="bi bi-check-circle-fill"></i>
                                            Objetivo alcançado
                                        </span>

                                    <?php else: ?>

                                        <span>
                                            Falta <?= formatarMoeda($meta["restante"]) ?>
                                        </span>

                                    <?php endif; ?>

                                </div>

                                <details class="movimentacao-detalhes">

                                    <summary>
                                        <i class="bi bi-arrow-left-right"></i>
                                        Registrar movimentação
                                        <i class="bi bi-chevron-down seta-detalhes"></i>
                                    </summary>

                                    <form method="POST" class="formulario-movimentacao">

                                        <input type="hidden" name="token" value="<?= escapar($token) ?>">
                                        <input type="hidden" name="acao" value="movimentar">
                                        <input type="hidden" name="id_meta" value="<?= (int) $meta["cd_meta"] ?>">

                                        <div class="campo">
                                            <label>Tipo</label>

                                            <select name="tipo_movimentacao" required>
                                                <option value="Deposito">Depósito</option>
                                                <option value="Retirada">Retirada</option>
                                            </select>
                                        </div>

                                        <div class="campo">
                                            <label>Valor</label>

                                            <div class="campo-moeda">
                                                <span>R$</span>
                                                <input
                                                    type="number"
                                                    name="valor"
                                                    min="0.01"
                                                    step="0.01"
                                                    placeholder="0,00"
                                                    required
                                                >
                                            </div>
                                        </div>

                                        <div class="campo">
                                            <label>Data</label>
                                            <input
                                                type="date"
                                                name="data_movimentacao"
                                                value="<?= date("Y-m-d") ?>"
                                                required
                                            >
                                        </div>

                                        <div class="campo">
                                            <label>Descrição</label>
                                            <input
                                                type="text"
                                                name="descricao_movimentacao"
                                                maxlength="200"
                                                placeholder="Opcional"
                                            >
                                        </div>

                                        <button type="submit" class="botao-principal botao-movimentar">
                                            <i class="bi bi-check-lg"></i>
                                            Salvar movimentação
                                        </button>

                                    </form>

                                </details>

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

</body>
</html>