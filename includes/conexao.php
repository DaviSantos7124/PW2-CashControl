<?php

$servidor = "sql301.infinityfree.com";
$usuario = "if0_43569443";
$senha = "bGd0OW1D2h";
$name = "if0_43569443_pw2_cashcontrol";
$porta = 3306;

$conexao = new mysqli(
    $servidor,
    $usuario,
    $senha,
    $name,
    $porta
);

if ($conexao->connect_error) {
    die("Erro ao conectar ao banco de dados.");
}

$conexao->set_charset("utf8mb4");

?>