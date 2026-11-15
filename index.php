<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.html');
    exit;
}

$code = strtoupper(trim($_POST['myCode'] ?? ''));

if ($code === '') {
    header('Location: index.html?error=' . urlencode('Please enter a code.'));
    exit;
}

$pdo  = getDB();
$stmt = $pdo->prepare(
    'SELECT * FROM ' . TBL_MYSTERY . ' WHERE ' . COL_M_CODE . ' = ? LIMIT 1'
);
$stmt->execute([$code]);
$mystery = $stmt->fetch();

if ($mystery) {
    $_SESSION['mysteryID']   = $mystery[COL_M_ID];
    $_SESSION['mysteryName'] = $mystery[COL_M_NAME];
    $_SESSION['mysteryDesc'] = $mystery[COL_M_DESC];
    $_SESSION['pClues']      = $mystery[COL_M_PCLUES];
    header('Location: mystery.php');
    exit;
}

header('Location: index.html?error=' . urlencode('Code not recognized. Please try again.'));
exit;
