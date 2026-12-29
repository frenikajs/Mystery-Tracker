<?php
session_start();
require_once 'config.php';

// Require a valid session chain
if (empty($_SESSION['mysteryID']) || empty($_SESSION['clue'])) {
    header('Location: index.php');
    exit;
}

$mysteryID = (int) $_SESSION['mysteryID'];
$clue      = $_SESSION['clue'];

$error = '';

$clueSelectCols =
    COL_C_ID           . ' AS ' . COL_C_ID           . ',' .
    COL_C_ACCESS       . ' AS ' . COL_C_ACCESS        . ',' .
    COL_C_MYSTERY_ID   . ' AS ' . COL_C_MYSTERY_ID    . ',' .
    COL_C_ORDER        . ' AS ' . COL_C_ORDER          . ',' .
    COL_C_TEXT         . ' AS ' . COL_C_TEXT           . ',' .
    COL_C_FILE         . ' AS ' . COL_C_FILE           . ',' .
    COL_C_INSTRUCTIONS . ' AS ' . COL_C_INSTRUCTIONS;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['go_back'])) {
    $pdo          = getDB();
    $currentOrder = (int) $clue[COL_C_ORDER];
    $stmt = $pdo->prepare(
        'SELECT ' . $clueSelectCols . ' FROM ' . TBL_CLUES .
        ' WHERE ' . COL_C_MYSTERY_ID . ' = ? AND ' . COL_C_ORDER . ' < ? ORDER BY ' . COL_C_ORDER . ' DESC LIMIT 1'
    );
    $stmt->execute([$mysteryID, $currentOrder]);
    $prevClue = $stmt->fetch();
    if ($prevClue) {
        $_SESSION['clue'] = $prevClue;
    }
    header('Location: clues.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nextInput = strtoupper(trim($_POST['nextCode'] ?? ''));

    if ($nextInput === '') {
        $error = 'Please enter a code to proceed.';
    } else {
        $pdo          = getDB();
        $currentOrder = (int) $clue[COL_C_ORDER];

        $stmt = $pdo->prepare(
            'SELECT ' . $clueSelectCols . ' FROM ' . TBL_CLUES .
            ' WHERE ' . COL_C_MYSTERY_ID . ' = ? AND ' . COL_C_ORDER . ' = ? LIMIT 1'
        );
        $stmt->execute([$mysteryID, $currentOrder + 1]);
        $nextClue = $stmt->fetch();

        if ($nextClue && strtoupper($nextClue[COL_C_ACCESS]) === $nextInput) {
            $_SESSION['clue'] = $nextClue;
            header('Location: clues.php');
            exit;
        } else {
            $error = 'That code didn\'t work. Keep looking!';
        }
    }
}

$instructions = $clue[COL_C_INSTRUCTIONS];
$clueText     = $clue[COL_C_TEXT];
$clueFile     = $clue[COL_C_FILE];
$hasFile      = ($clueFile !== '' && file_exists(UPLOAD_DIR . basename($clueFile)));
$ext          = $hasFile ? strtolower(pathinfo($clueFile, PATHINFO_EXTENSION)) : '';

// Check if this is the last clue and a solution exists
$pdo      = getDB();
$lastStmt = $pdo->prepare(
    'SELECT 1 FROM ' . TBL_CLUES . ' WHERE ' . COL_C_MYSTERY_ID . ' = ? AND ' . COL_C_ORDER . ' > ? LIMIT 1'
);
$lastStmt->execute([$mysteryID, (int) $clue[COL_C_ORDER]]);
$isLastClue = !(bool) $lastStmt->fetchColumn();

$showSolveButton = false;
if ($isLastClue) {
    $solStmt = $pdo->prepare('SELECT 1 FROM ' . TBL_SOLUTIONS . ' WHERE ' . COL_S_MYSTERY_ID . ' = ? LIMIT 1');
    $solStmt->execute([$mysteryID]);
    $showSolveButton = (bool) $solStmt->fetchColumn();
}

$hasPrev = false;
if ($_SESSION['pClues']) {
    $prevStmt = $pdo->prepare(
        'SELECT 1 FROM ' . TBL_CLUES . ' WHERE ' . COL_C_MYSTERY_ID . ' = ? AND ' . COL_C_ORDER . ' < ? LIMIT 1'
    );
    $prevStmt->execute([$mysteryID, (int) $clue[COL_C_ORDER]]);
    $hasPrev = (bool) $prevStmt->fetchColumn();
}

// Load CSS attribute overrides for this mystery
$attrStmt = $pdo->prepare(
    'SELECT ' . COL_A_CSS . ', ' . COL_A_VALUE .
    ' FROM ' . TBL_ATTRIBUTES .
    ' WHERE ' . COL_A_MYSTERY_ID . ' = ?'
);
$attrStmt->execute([$mysteryID]);
$mysteryAttrs = $attrStmt->fetchAll();

// Load hints for this clue
$hints = [];
if (!empty($clue[COL_C_ID])) {
    $pdo  = getDB();
    $stmt = $pdo->prepare(
        'SELECT ' . COL_H_TEXT . ' AS hintText, ' . COL_H_FILE . ' AS hintFile
         FROM ' . TBL_HINTS . '
         WHERE ' . COL_H_CLUE_ID . ' = ?
         ORDER BY ' . COL_H_ORDER . ' ASC'
    );
    $stmt->execute([(int) $clue[COL_C_ID]]);
    $hints = $stmt->fetchAll();
}

// Build a safe JS array of hint data for the reveal script
$hintsJson = json_encode(array_map(function ($h) {
    $file    = $h['hintFile'] ?? '';
    $hExt    = $file !== '' ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '';
    $fileUrl = ($file !== '' && file_exists(UPLOAD_DIR . basename($file)))
               ? UPLOAD_WEB . basename($file) : '';
    return ['text' => $h['hintText'], 'fileUrl' => $fileUrl, 'ext' => $hExt];
}, $hints));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clue</title>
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

        <h2 style="margin-bottom:1rem;">Clue #<?= (int) $clue[COL_C_ORDER] ?></h2>

        <?php if ($instructions !== ''): ?>
            <p class="instructions"><?= nl2br(htmlspecialchars($instructions)) ?></p>
        <?php endif; ?>

        <p class="clue-text"><?= nl2br(htmlspecialchars($clueText)) ?></p>

        <?php if ($hasFile): ?>
            <div class="clue-file-wrap">
                <?php if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])): ?>
                    <img
                        src="<?= htmlspecialchars(UPLOAD_WEB . basename($clueFile)) ?>"
                        alt="Clue image"
                    >
                <?php elseif ($ext === 'pdf'): ?>
                    <iframe
                        src="<?= htmlspecialchars(UPLOAD_WEB . basename($clueFile)) ?>"
                        title="Clue document"
                    >
                        <p>Your browser cannot display the PDF.
                            <a href="<?= htmlspecialchars(UPLOAD_WEB . basename($clueFile)) ?>" target="_blank">
                                Open it here
                            </a>.
                        </p>
                    </iframe>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($hints)): ?>
        <hr class="divider">
        <div style="text-align:center;">
            <button type="button" class="btn btn-secondary"
                    style="font-size:0.9rem;"
                    onclick="openHintsModal()">
                Need a hint?
            </button>
        </div>
        <?php endif; ?>

        <?php if ($showSolveButton): ?>
        <hr class="divider">
        <div style="text-align:center;">
            <a href="solution.php" class="btn" style="font-size:1rem;">Ready to solve?</a>
        </div>
        <?php elseif ($_SESSION['pClues']): ?>
        <hr class="divider">
        <form method="POST" action="clues.php">
            <div class="input-row">
                <label for="nextCode">Ready to proceed?</label>
                <input
                    type="text"
                    name="nextCode"
                    id="nextCode"
                    class="code-input"
                    placeholder="Enter code"
                    autocomplete="off"
                    maxlength="10"
                    autofocus
                >
                <button type="submit">Proceed</button>
            </div>
            <?php if ($error): ?>
                <div class="error" style="margin-top:0.8rem;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <hr class="divider">
        <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
            <?php if ($hasPrev): ?>
            <form method="POST" action="clues.php">
                <input type="hidden" name="go_back" value="1">
                <button type="submit" class="btn btn-secondary" style="font-size:0.88rem;">&#8592; Previous Clue</button>
            </form>
            <?php endif; ?>
            <a href="mystery.php" class="btn btn-secondary" style="font-size:0.88rem;">&#8962; Back to Mystery</a>
        </div>
    </div>
<?php if (!empty($hints)): ?>
<!-- Hints modal -->
<div id="hints-modal" style="
        display:none; position:fixed; inset:0;
        background:rgba(0,0,0,0.65); z-index:1000;
        align-items:center; justify-content:center; padding:1rem;">
    <div style="
            background:#1c1c2e; border:1px solid #2e2e4a; border-radius:12px;
            padding:2rem; width:100%; max-width:560px;
            max-height:90vh; overflow-y:auto;
            box-shadow:0 16px 48px rgba(0,0,0,0.6);">

        <!-- Header -->
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
            <h2 id="hints-modal-title" style="margin:0; color:#a78bfa;">Hints</h2>
            <button onclick="closeHintsModal()"
                    style="background:none; border:none; color:#94a3b8; font-size:1.5rem;
                           cursor:pointer; line-height:1; padding:0.2rem 0.4rem; border-radius:4px;">
                &times;
            </button>
        </div>

        <!-- List view: one button per hint -->
        <div id="hints-list">
            <?php foreach ($hints as $i => $h): ?>
                <button type="button"
                        onclick="showHint(<?= $i ?>)"
                        style="display:block; width:100%; text-align:left;
                               background:#12122a; border:1px solid #3a3a5c; border-radius:8px;
                               color:#e8e8f0; font-size:0.95rem; font-weight:600;
                               padding:0.75rem 1rem; margin-bottom:0.5rem; cursor:pointer;
                               transition:border-color 0.2s, background 0.2s;"
                        onmouseover="this.style.background='#1a1a3e'; this.style.borderColor='#6d28d9';"
                        onmouseout="this.style.background='#12122a'; this.style.borderColor='#3a3a5c';">
                    Hint #<?= $i + 1 ?>
                </button>
            <?php endforeach; ?>
        </div>

        <!-- Detail view: individual hint content -->
        <div id="hints-detail" style="display:none;">
            <button type="button" onclick="backToHintList()"
                    style="background:none; border:none; color:#a78bfa; font-size:0.88rem;
                           cursor:pointer; padding:0; margin-bottom:1.2rem; display:flex;
                           align-items:center; gap:0.3rem;">
                &#8592; Back to Hints
            </button>
            <p id="hint-number" style="font-size:0.78rem; font-weight:700; color:#7c5ac8;
                                       text-transform:uppercase; letter-spacing:0.5px;
                                       margin-bottom:0.6rem;"></p>
            <p id="hint-text" style="color:#e2e8f0; line-height:1.7; margin:0;"></p>
            <div id="hint-file" style="margin-top:0.75rem;"></div>
        </div>
    </div>
</div>

<script>
const hints = <?= $hintsJson ?>;

function openHintsModal() {
    backToHintList();
    document.getElementById('hints-modal').style.display = 'flex';
}

function closeHintsModal() {
    document.getElementById('hints-modal').style.display = 'none';
}

function showHint(index) {
    const h = hints[index];

    document.getElementById('hint-number').textContent = 'Hint #' + (index + 1);

    const textEl = document.getElementById('hint-text');
    textEl.innerHTML = h.text
        ? h.text.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>')
        : '';
    textEl.style.display = h.text ? '' : 'none';

    const fileEl = document.getElementById('hint-file');
    fileEl.innerHTML = '';
    if (h.fileUrl) {
        const isImg = ['png','jpg','jpeg','gif','webp'].includes(h.ext);
        if (isImg) {
            const img = document.createElement('img');
            img.src   = h.fileUrl;
            img.alt   = 'Hint image';
            img.style.cssText = 'max-width:100%; border-radius:8px; border:1px solid #3e3e6a;';
            fileEl.appendChild(img);
        } else if (h.ext === 'pdf') {
            const fr = document.createElement('iframe');
            fr.src   = h.fileUrl;
            fr.title = 'Hint document';
            fr.style.cssText = 'width:100%; height:320px; border:1px solid #3e3e6a; border-radius:8px;';
            fileEl.appendChild(fr);
        }
    }

    document.getElementById('hints-list').style.display   = 'none';
    document.getElementById('hints-detail').style.display = '';
    document.getElementById('hints-modal-title').textContent = 'Hint #' + (index + 1);
}

function backToHintList() {
    document.getElementById('hints-list').style.display   = '';
    document.getElementById('hints-detail').style.display = 'none';
    document.getElementById('hints-modal-title').textContent = 'Hints';
}

document.getElementById('hints-modal').addEventListener('click', function(e) {
    if (e.target === this) closeHintsModal();
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeHintsModal();
});
</script>
<?php endif; ?>
</body>
</html>
