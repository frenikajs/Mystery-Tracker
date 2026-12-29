<?php
session_start();
require_once 'config.php';

// Require a valid session from the welcome page
if (empty($_SESSION['mysteryID'])) {
    header('Location: index.php');
    exit;
}

$mysteryID   = (int) $_SESSION['mysteryID'];
$name        = $_SESSION['mysteryName'];
$description = $_SESSION['mysteryDesc'];
$pClues      = (bool) $_SESSION['pClues'];

$error = '';

$clueSelectCols =
    COL_C_ID           . ' AS ' . COL_C_ID           . ',' .
    COL_C_ACCESS       . ' AS ' . COL_C_ACCESS        . ',' .
    COL_C_MYSTERY_ID   . ' AS ' . COL_C_MYSTERY_ID    . ',' .
    COL_C_ORDER        . ' AS ' . COL_C_ORDER          . ',' .
    COL_C_TEXT         . ' AS ' . COL_C_TEXT           . ',' .
    COL_C_FILE         . ' AS ' . COL_C_FILE           . ',' .
    COL_C_INSTRUCTIONS . ' AS ' . COL_C_INSTRUCTIONS;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = getDB();

    if ($pClues) {
        $accessCode = strtoupper(trim($_POST['accessCode'] ?? ''));

        if ($accessCode === '') {
            $error = 'Please enter an access code.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT ' . $clueSelectCols . ' FROM ' . TBL_CLUES .
                ' WHERE ' . COL_C_ACCESS . ' = ? AND ' . COL_C_MYSTERY_ID . ' = ? LIMIT 1'
            );
            $stmt->execute([$accessCode, $mysteryID]);
            $clue = $stmt->fetch();

            if ($clue) {
                $_SESSION['clue'] = $clue;
                header('Location: clues.php');
                exit;
            } else {
                $error = 'Access code not recognized. Please try again.';
            }
        }
    } else {
        $clueID     = (int) ($_POST['clueID'] ?? 0);
        $clueNumber = (int) ($_POST['clueNumber'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT ' . $clueSelectCols . ' FROM ' . TBL_CLUES .
            ' WHERE ' . COL_C_ID . ' = ? AND ' . COL_C_MYSTERY_ID . ' = ? LIMIT 1'
        );
        $stmt->execute([$clueID, $mysteryID]);
        $clue = $stmt->fetch();

        if ($clue) {
            $_SESSION['clue']        = $clue;
            $_SESSION['clueNumber']  = $clueNumber;
            header('Location: clues.php');
            exit;
        }
    }
}

// Load clues for free-access mysteries
$freeClues = [];
$pdo = getDB();
if (!$pClues) {
    $stmt = $pdo->prepare(
        'SELECT ' . COL_C_ID . ', ' . COL_C_ORDER . ' FROM ' . TBL_CLUES .
        ' WHERE ' . COL_C_MYSTERY_ID . ' = ? ORDER BY ' . COL_C_ORDER . ' ASC'
    );
    $stmt->execute([$mysteryID]);
    $freeClues = $stmt->fetchAll();
}

// Check if a solution exists for this mystery
$solStmt = $pdo->prepare('SELECT 1 FROM ' . TBL_SOLUTIONS . ' WHERE ' . COL_S_MYSTERY_ID . ' = ? LIMIT 1');
$solStmt->execute([$mysteryID]);
$hasSolution = (bool) $solStmt->fetchColumn();

// Load CSS attribute overrides for this mystery
$attrStmt = $pdo->prepare(
    'SELECT ' . COL_A_CSS . ', ' . COL_A_VALUE .
    ' FROM ' . TBL_ATTRIBUTES .
    ' WHERE ' . COL_A_MYSTERY_ID . ' = ?'
);
$attrStmt->execute([$mysteryID]);
$mysteryAttrs = $attrStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($name) ?></title>
    <link rel="stylesheet" href="style.css">
    <?php if (!empty($mysteryAttrs)): ?>
    <style>
    body {
        <?php foreach ($mysteryAttrs as $attr): ?>
        <?= htmlspecialchars($attr[COL_A_CSS], ENT_QUOTES, 'UTF-8') ?>: <?= htmlspecialchars($attr[COL_A_VALUE], ENT_QUOTES, 'UTF-8') ?>;
        <?php endforeach; ?>
    }
    </style>
    <?php endif; ?>
</head>
<body>
    <div class="card">
        <h1 class="mystery-title"><?= htmlspecialchars($name) ?></h1>
        <p class="description"><?= nl2br(htmlspecialchars($description)) ?></p>

        <?php if ($pClues): ?>
            <hr class="divider">
            <form method="POST" action="mystery.php">
                <div class="input-row">
                    <label for="accessCode">Ready to begin?</label>
                    <input
                        type="text"
                        name="accessCode"
                        id="accessCode"
                        class="code-input"
                        placeholder="Access code"
                        autocomplete="off"
                        maxlength="10"
                        value="<?= htmlspecialchars($_POST['accessCode'] ?? '') ?>"
                    >
                    <button type="submit">Go</button>
                </div>
                <?php if ($error): ?>
                    <div class="error" style="margin-top:0.8rem;"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
            </form>

        <?php elseif ($freeClues): ?>
            <hr class="divider">
            <div style="display:flex; flex-wrap:wrap; gap:0.75rem; margin-top:0.5rem;">
                <?php foreach ($freeClues as $i => $c): ?>
                    <form method="POST" action="mystery.php">
                        <input type="hidden" name="clueID" value="<?= (int) $c[COL_C_ID] ?>">
                        <input type="hidden" name="clueNumber" value="<?= $i + 1 ?>">
                        <button type="submit" class="btn">Clue #<?= $i + 1 ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($hasSolution && !$pClues): ?>
            <hr class="divider">
            <div style="text-align:center;">
                <a href="solution.php" class="btn" style="font-size:1rem;">Ready to solve?</a>
            </div>
        <?php endif; ?>

    </div>
</body>
</html>
