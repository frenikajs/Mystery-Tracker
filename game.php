<?php
session_start();

// -----------------------------
// Simple Candy-Land style path unlock prototype
// -----------------------------
// How it works:
// 1. Each tile on the path is a level.
// 2. Only the next unlocked tile can be played.
// 3. Solving a tile's puzzle unlocks the following tile.
// 4. Progress is stored in PHP session for this prototype.
//    Later, move progress to MySQL so users can log in and save progress.

$pathSteps = [
    1 => [
        'title' => 'Gumdrop Gate',
        'question' => 'What is 3 + 4?',
        'answer' => '7',
        'x' => 40,
        'y' => 40,
        'color' => '#ff8fab'
    ],
    2 => [
        'title' => 'Lollipop Lane',
        'question' => 'What color do you get when you mix red and blue?',
        'answer' => 'purple',
        'x' => 170,
        'y' => 100,
        'color' => '#ffc6ff'
    ],
    3 => [
        'title' => 'Chocolate Bend',
        'question' => 'Type this word backward: LEVEL',
        'answer' => 'level',
        'x' => 300,
        'y' => 50,
        'color' => '#cdb4db'
    ],
    4 => [
        'title' => 'Candy Cane Curve',
        'question' => 'What is 10 - 6?',
        'answer' => '4',
        'x' => 430,
        'y' => 120,
        'color' => '#bde0fe'
    ],
    5 => [
        'title' => 'Frosting Finish',
        'question' => 'What word completes this phrase: ice ____?',
        'answer' => 'cream',
        'x' => 560,
        'y' => 70,
        'color' => '#a2d2ff'
    ],
];

$totalSteps = count($pathSteps);

if (!isset($_SESSION['unlocked_step'])) {
    $_SESSION['unlocked_step'] = 1;
}

if (!isset($_SESSION['completed_steps'])) {
    $_SESSION['completed_steps'] = [];
}

$message = '';
$currentStep = isset($_GET['step']) ? (int) $_GET['step'] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedStep = isset($_POST['step']) ? (int) $_POST['step'] : 0;
    $submittedAnswer = isset($_POST['answer']) ? trim(strtolower($_POST['answer'])) : '';

    if (
        isset($pathSteps[$submittedStep]) &&
        $submittedStep <= $_SESSION['unlocked_step']
    ) {
        $correctAnswer = strtolower(trim($pathSteps[$submittedStep]['answer']));

        if ($submittedAnswer === $correctAnswer) {
            if (!in_array($submittedStep, $_SESSION['completed_steps'], true)) {
                $_SESSION['completed_steps'][] = $submittedStep;
            }

            if ($submittedStep === $_SESSION['unlocked_step'] && $_SESSION['unlocked_step'] < $totalSteps) {
                $_SESSION['unlocked_step']++;
            }

            if ($submittedStep === $totalSteps) {
                $message = 'You finished the whole path!';
            } else {
                $message = 'Correct! The next path has been unlocked.';
            }

            $currentStep = null;
        } else {
            $message = 'That answer is not correct yet. Try again.';
            $currentStep = $submittedStep;
        }
    }
}

if (isset($_GET['reset']) && $_GET['reset'] === '1') {
    $_SESSION['unlocked_step'] = 1;
    $_SESSION['completed_steps'] = [];
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

function isCompleted(int $step): bool
{
    return in_array($step, $_SESSION['completed_steps'], true);
}

function isUnlocked(int $step): bool
{
    return $step <= $_SESSION['unlocked_step'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Path Puzzle Game</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: linear-gradient(to bottom, #fff0f6, #f8edff);
            color: #333;
        }

        .page {
            max-width: 1000px;
            margin: 0 auto;
            padding: 24px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        h1 {
            margin: 0;
            font-size: 2rem;
        }

        .controls a {
            display: inline-block;
            padding: 10px 14px;
            background: #ff5d8f;
            color: white;
            text-decoration: none;
            border-radius: 999px;
            font-weight: bold;
        }

        .status {
            background: white;
            border-radius: 18px;
            padding: 14px 18px;
            margin-bottom: 18px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.08);
        }

        .message {
            background: #fff9c4;
            border-left: 6px solid #f9a826;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 18px;
        }

        .board-wrap {
            background: rgba(255,255,255,0.85);
            border-radius: 28px;
            padding: 24px;
            box-shadow: 0 16px 35px rgba(0,0,0,0.1);
            overflow-x: auto;
        }

        .board {
            position: relative;
            width: 700px;
            height: 220px;
            margin: 0 auto;
        }

        .path-line {
            position: absolute;
            top: 100px;
            left: 55px;
            width: 540px;
            height: 10px;
            background: repeating-linear-gradient(
                90deg,
                #ffd6e0 0,
                #ffd6e0 20px,
                #ffe8f0 20px,
                #ffe8f0 40px
            );
            border-radius: 999px;
            z-index: 1;
        }

        .tile {
            position: absolute;
            width: 90px;
            text-align: center;
            z-index: 2;
        }

        .tile-button,
        .tile-locked {
            width: 76px;
            height: 76px;
            border-radius: 50%;
            border: 4px solid white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
            font-size: 1.1rem;
            font-weight: bold;
        }

        .tile-button {
            cursor: pointer;
            text-decoration: none;
            color: #333;
        }

        .tile-button:hover {
            transform: scale(1.05);
        }

        .tile-locked {
            background: #d9d9d9;
            color: #777;
            opacity: 0.7;
        }

        .tile-title {
            font-size: 0.9rem;
            font-weight: bold;
        }

        .tile-sub {
            font-size: 0.75rem;
            color: #666;
            margin-top: 3px;
        }

        .completed-badge {
            display: inline-block;
            margin-top: 4px;
            font-size: 0.7rem;
            background: #d8f3dc;
            padding: 3px 8px;
            border-radius: 999px;
            font-weight: bold;
        }

        .puzzle-card {
            background: white;
            border-radius: 24px;
            padding: 24px;
            margin-top: 22px;
            box-shadow: 0 16px 35px rgba(0,0,0,0.1);
        }

        .puzzle-card h2 {
            margin-top: 0;
        }

        .question-box {
            background: #f9f4ff;
            padding: 18px;
            border-radius: 16px;
            margin: 16px 0;
            font-size: 1.1rem;
        }

        .answer-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        input[type="text"] {
            flex: 1;
            min-width: 240px;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid #ccc;
            font-size: 1rem;
        }

        button {
            padding: 12px 18px;
            border: none;
            border-radius: 12px;
            background: #6c63ff;
            color: white;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            opacity: 0.92;
        }

        .tiny-note {
            color: #666;
            font-size: 0.88rem;
            margin-top: 12px;
        }

        @media (max-width: 768px) {
            .board {
                width: 700px;
            }
        }
    </style>
</head>
<body>
<div class="page">
    <div class="header">
        <div>
            <h1>Sweet Path Puzzle Game</h1>
            <div>Complete each stop to unlock the next one.</div>
        </div>
        <div class="controls">
            <a href="?reset=1">Reset Progress</a>
        </div>
    </div>

    <div class="status">
        <strong>Current unlocked path:</strong> <?php echo (int) $_SESSION['unlocked_step']; ?> of <?php echo $totalSteps; ?>
        <br>
        <strong>Completed:</strong> <?php echo count($_SESSION['completed_steps']); ?>
    </div>

    <?php if ($message !== ''): ?>
        <div class="message"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="board-wrap">
        <div class="board">
            <div class="path-line"></div>

            <?php foreach ($pathSteps as $step => $data): ?>
                <div class="tile" style="left: <?php echo (int) $data['x']; ?>px; top: <?php echo (int) $data['y']; ?>px;">
                    <?php if (isUnlocked($step)): ?>
                        <a
                            class="tile-button"
                            href="?step=<?php echo $step; ?>"
                            style="background: <?php echo htmlspecialchars($data['color'], ENT_QUOTES, 'UTF-8'); ?>;"
                        >
                            <?php echo $step; ?>
                        </a>
                    <?php else: ?>
                        <div class="tile-locked">🔒</div>
                    <?php endif; ?>

                    <div class="tile-title"><?php echo htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="tile-sub">
                        <?php echo isUnlocked($step) ? 'Available' : 'Locked'; ?>
                    </div>
                    <?php if (isCompleted($step)): ?>
                        <div class="completed-badge">Solved</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($currentStep !== null && isset($pathSteps[$currentStep]) && isUnlocked($currentStep)): ?>
        <div class="puzzle-card">
            <h2><?php echo htmlspecialchars($pathSteps[$currentStep]['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
            <p>Solve this puzzle to continue down the path.</p>

            <div class="question-box">
                <?php echo htmlspecialchars($pathSteps[$currentStep]['question'], ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <form method="post">
                <input type="hidden" name="step" value="<?php echo $currentStep; ?>">
                <div class="answer-row">
                    <input type="text" name="answer" placeholder="Type your answer" autocomplete="off" required>
                    <button type="submit">Submit Answer</button>
                </div>
            </form>

            <div class="tiny-note">
                In a real version, each path can open a full puzzle page, mini-game, riddle, drag-and-drop challenge, or story task.
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
