<?php
session_start();
require_once 'config.php';

if (empty($_SESSION['mysteryID'])) {
    header('Location: index.php');
    exit;
}

$mysteryID = (int) $_SESSION['mysteryID'];

$pdo  = getDB();
$stmt = $pdo->prepare(
    'SELECT
        ' . COL_S_ID           . ' AS ' . COL_S_ID           . ',
        ' . COL_S_ACCESS       . ' AS ' . COL_S_ACCESS        . ',
        ' . COL_S_TEXT         . ' AS ' . COL_S_TEXT          . ',
        ' . COL_S_FILE         . ' AS ' . COL_S_FILE          . ',
        ' . COL_S_INSTRUCTIONS . ' AS ' . COL_S_INSTRUCTIONS  . '
     FROM ' . TBL_SOLUTIONS . '
     WHERE ' . COL_S_MYSTERY_ID . ' = ?
     LIMIT 1'
);
$stmt->execute([$mysteryID]);
$solution = $stmt->fetch();

if (!$solution) {
    header('Location: mystery.php');
    exit;
}

// Load CSS attribute overrides for this mystery
$attrStmt = $pdo->prepare(
    'SELECT ' . COL_A_CSS . ', ' . COL_A_VALUE .
    ' FROM ' . TBL_ATTRIBUTES .
    ' WHERE ' . COL_A_MYSTERY_ID . ' = ?'
);
$attrStmt->execute([$mysteryID]);
$mysteryAttrs = $attrStmt->fetchAll();

$solved       = false;
$error        = '';
$instructions = $solution[COL_S_INSTRUCTIONS];
$solutionText = $solution[COL_S_TEXT];
$solutionFile = $solution[COL_S_FILE];
$hasFile      = ($solutionFile !== '' && file_exists(UPLOAD_DIR . basename($solutionFile)));
$ext          = $hasFile ? strtolower(pathinfo($solutionFile, PATHINFO_EXTENSION)) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = strtoupper(trim($_POST['accessCode'] ?? ''));
    if ($input === '') {
        $error = 'Please enter a code.';
    } elseif ($input === strtoupper($solution[COL_S_ACCESS])) {
        $solved = true;
    } else {
        $error = 'That\'s not it. Keep thinking!';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solution</title>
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
    <style>
        #fireworks-canvas {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 999;
        }
        .solution-reveal {
            animation: fadeInUp 0.6s ease both;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
<?php if ($solved): ?>
<canvas id="fireworks-canvas"></canvas>
<?php endif; ?>

<div class="card">
    <?php if (!$solved): ?>
    <h1 style="font-size:2rem; text-align:center; margin-bottom:1.5rem; color:#a78bfa;">
        Think you solved it?
    </h1>

    <?php if ($instructions !== ''): ?>
        <p class="instructions"><?= nl2br(htmlspecialchars($instructions)) ?></p>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (!$solved): ?>
    <form method="POST" action="solution.php">
        <div class="input-row">
            <label for="accessCode">Enter the solution code:</label>
            <input
                type="text"
                name="accessCode"
                id="accessCode"
                class="code-input"
                placeholder="Enter code"
                autocomplete="off"
                maxlength="20"
                autofocus
            >
            <button type="submit">Submit</button>
        </div>
        <?php if ($error): ?>
            <div class="error" style="margin-top:0.8rem;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
    </form>

    <?php else: ?>
    <div class="solution-reveal" style="text-align:center; margin-bottom:1.5rem;">
        <h1 style="font-size:3rem; color:#86efac; font-weight:800; margin:0 0 0.25rem;">
            &#127881; You solved it! &#127881;
        </h1>
    </div>

    <?php if ($solutionText !== ''): ?>
        <p class="clue-text solution-reveal"><?= nl2br(htmlspecialchars($solutionText)) ?></p>
    <?php endif; ?>

    <?php if ($hasFile): ?>
        <div class="clue-file-wrap solution-reveal">
            <?php if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'])): ?>
                <img
                    src="<?= htmlspecialchars(UPLOAD_WEB . basename($solutionFile)) ?>"
                    alt="Solution image"
                >
            <?php elseif ($ext === 'pdf'): ?>
                <iframe
                    src="<?= htmlspecialchars(UPLOAD_WEB . basename($solutionFile)) ?>"
                    title="Solution document"
                >
                    <p>Your browser cannot display the PDF.
                        <a href="<?= htmlspecialchars(UPLOAD_WEB . basename($solutionFile)) ?>" target="_blank">
                            Open it here
                        </a>.
                    </p>
                </iframe>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if (!$solved): ?>
    <hr class="divider">
    <a href="mystery.php" class="btn btn-secondary" style="font-size:0.88rem;">&#8592; Back to Mystery</a>
    <?php endif; ?>
</div>

<?php if ($solved): ?>
<script>
(function () {
    const canvas = document.getElementById('fireworks-canvas');
    const ctx    = canvas.getContext('2d');

    canvas.width  = window.innerWidth;
    canvas.height = window.innerHeight;
    window.addEventListener('resize', () => {
        canvas.width  = window.innerWidth;
        canvas.height = window.innerHeight;
    });

    const particles = [];
    const colors    = ['#a78bfa','#86efac','#fbbf24','#f472b6','#60a5fa','#fb923c','#34d399'];

    function randomBetween(a, b) { return a + Math.random() * (b - a); }

    function launch() {
        const x = randomBetween(canvas.width * 0.2, canvas.width * 0.8);
        const y = randomBetween(canvas.height * 0.15, canvas.height * 0.5);
        const count = 80 + Math.floor(Math.random() * 60);
        for (let i = 0; i < count; i++) {
            const angle  = Math.random() * Math.PI * 2;
            const speed  = randomBetween(2, 9);
            particles.push({
                x, y,
                vx:    Math.cos(angle) * speed,
                vy:    Math.sin(angle) * speed,
                alpha: 1,
                decay: randomBetween(0.012, 0.025),
                radius: randomBetween(2, 5),
                color:  colors[Math.floor(Math.random() * colors.length)],
            });
        }
    }

    let launches = 0;
    const maxLaunches = 12;
    const launchInterval = setInterval(() => {
        launch();
        launches++;
        if (launches >= maxLaunches) clearInterval(launchInterval);
    }, 400);

    function animate() {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        for (let i = particles.length - 1; i >= 0; i--) {
            const p = particles[i];
            p.x    += p.vx;
            p.y    += p.vy;
            p.vy   += 0.15;
            p.vx   *= 0.98;
            p.alpha -= p.decay;
            if (p.alpha <= 0) { particles.splice(i, 1); continue; }
            ctx.globalAlpha = p.alpha;
            ctx.beginPath();
            ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
            ctx.fillStyle = p.color;
            ctx.fill();
        }
        ctx.globalAlpha = 1;
        if (particles.length > 0 || launches < maxLaunches) {
            requestAnimationFrame(animate);
        }
    }

    animate();
})();
</script>
<?php endif; ?>
</body>
</html>
