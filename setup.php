<?php
require_once 'config.php';

// Only allow running this from the browser when explicitly confirmed
$confirmed = isset($_GET['confirm']) && $_GET['confirm'] === 'yes';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="card" style="margin-top:3rem;">
    <h2>Database Setup</h2>
    <p style="color:#94a3b8; margin-bottom:1.5rem;">
        This will create the required tables in your configured database using the
        table and column names defined in <code>configs/tables.php</code> and
        <code>configs/columns.php</code>.
    </p>

    <?php if (!$confirmed): ?>
        <p style="margin-bottom:1rem;">
            <strong>Table:</strong> <code><?= TBL_MYSTERY ?></code> &mdash;
            Primary key: <code><?= COL_M_ID ?></code> (auto-increment, starts at 1)
        </p>
        <p style="margin-bottom:1rem;">
            <strong>Table:</strong> <code><?= TBL_CLUES ?></code> &mdash;
            Primary key: <code><?= COL_C_ID ?></code> (auto-increment, starts at 1)<br>
            Foreign key: <code><?= COL_C_MYSTERY_ID ?></code> &rarr;
            <code><?= TBL_MYSTERY ?>.<?= COL_M_ID ?></code>
        </p>
        <p style="margin-bottom:1rem;">
            <strong>Table:</strong> <code><?= TBL_HINTS ?></code> &mdash;
            Primary key: <code><?= COL_H_ID ?></code> (auto-increment, starts at 1)<br>
            Foreign key: <code><?= COL_H_CLUE_ID ?></code> &rarr;
            <code><?= TBL_CLUES ?>.<?= COL_C_ID ?></code>
        </p>
        <p style="margin-bottom:1rem;">
            <strong>Table:</strong> <code><?= TBL_SOLUTIONS ?></code> &mdash;
            Primary key: <code><?= COL_S_ID ?></code> (auto-increment, starts at 1)<br>
            Foreign key: <code><?= COL_S_MYSTERY_ID ?></code> &rarr;
            <code><?= TBL_MYSTERY ?>.<?= COL_M_ID ?></code>
            (unique — one solution per mystery)
        </p>
        <p style="margin-bottom:1.5rem;">
            <strong>Table:</strong> <code><?= TBL_INTRODUCTIONS ?></code> &mdash;
            Primary key: <code><?= COL_I_ID ?></code> (auto-increment, starts at 1)<br>
            Foreign key: <code><?= COL_I_MYSTERY_ID ?></code> &rarr;
            <code><?= TBL_MYSTERY ?>.<?= COL_M_ID ?></code>
            (unique — one introduction per mystery)
        </p>
        <a href="setup.php?confirm=yes" class="btn">Create Tables</a>
    <?php else: ?>
        <?php
        $pdo    = getDB();
        $errors = [];
        $done   = [];

        if (DB_MODE === 'mysql') {
            $statements = [
                TBL_MYSTERY => '
                    CREATE TABLE IF NOT EXISTS `' . TBL_MYSTERY . '` (
                        `' . COL_M_ID     . '` INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `' . COL_M_NAME   . '` VARCHAR(250) NOT NULL DEFAULT \'\',
                        `' . COL_M_DESC   . '` VARCHAR(2000) NOT NULL DEFAULT \'\',
                        `' . COL_M_CODE   . '` VARCHAR(10)  NOT NULL,
                        `' . COL_M_PCLUES . '` TINYINT(1)   NOT NULL DEFAULT 0,
                        UNIQUE KEY uq_code (`' . COL_M_CODE . '`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ',
                TBL_CLUES => '
                    CREATE TABLE IF NOT EXISTS `' . TBL_CLUES . '` (
                        `' . COL_C_ID           . '` INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `' . COL_C_ACCESS       . '` VARCHAR(10)   NOT NULL DEFAULT \'\',
                        `' . COL_C_MYSTERY_ID   . '` INT           NOT NULL,
                        `' . COL_C_ORDER        . '` INT           NOT NULL DEFAULT 0,
                        `' . COL_C_TEXT         . '` VARCHAR(2000) NOT NULL DEFAULT \'\',
                        `' . COL_C_FILE         . '` VARCHAR(255)  NOT NULL DEFAULT \'\',
                        `' . COL_C_INSTRUCTIONS . '` VARCHAR(1000) NOT NULL DEFAULT \'\',
                        CONSTRAINT fk_clue_mystery
                            FOREIGN KEY (`' . COL_C_MYSTERY_ID . '`)
                            REFERENCES `' . TBL_MYSTERY . '` (`' . COL_M_ID . '`)
                            ON UPDATE CASCADE ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ',
                TBL_HINTS => '
                    CREATE TABLE IF NOT EXISTS `' . TBL_HINTS . '` (
                        `' . COL_H_ID         . '` INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `' . COL_H_CLUE_ID    . '` INT           NOT NULL,
                        `' . COL_H_MYSTERY_ID . '` INT           NOT NULL,
                        `' . COL_H_FILE       . '` VARCHAR(255)  NOT NULL DEFAULT \'\',
                        `' . COL_H_TEXT       . '` VARCHAR(2000) NOT NULL DEFAULT \'\',
                        `' . COL_H_ORDER      . '` INT           NOT NULL DEFAULT 0,
                        CONSTRAINT fk_hint_clue
                            FOREIGN KEY (`' . COL_H_CLUE_ID . '`)
                            REFERENCES `' . TBL_CLUES . '` (`' . COL_C_ID . '`)
                            ON UPDATE CASCADE ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ',
                TBL_SOLUTIONS => '
                    CREATE TABLE IF NOT EXISTS `' . TBL_SOLUTIONS . '` (
                        `' . COL_S_ID           . '` INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `' . COL_S_MYSTERY_ID   . '` INT           NOT NULL,
                        `' . COL_S_ACCESS       . '` VARCHAR(20)   NOT NULL DEFAULT \'\',
                        `' . COL_S_TEXT         . '` VARCHAR(2000) NOT NULL DEFAULT \'\',
                        `' . COL_S_FILE         . '` VARCHAR(255)  NOT NULL DEFAULT \'\',
                        `' . COL_S_INSTRUCTIONS . '` VARCHAR(200)  NOT NULL DEFAULT \'\',
                        UNIQUE KEY uq_sol_mystery (`' . COL_S_MYSTERY_ID . '`),
                        CONSTRAINT fk_solution_mystery
                            FOREIGN KEY (`' . COL_S_MYSTERY_ID . '`)
                            REFERENCES `' . TBL_MYSTERY . '` (`' . COL_M_ID . '`)
                            ON UPDATE CASCADE ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ',
                TBL_INTRODUCTIONS => '
                    CREATE TABLE IF NOT EXISTS `' . TBL_INTRODUCTIONS . '` (
                        `' . COL_I_ID           . '` INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
                        `' . COL_I_MYSTERY_ID   . '` INT           NOT NULL,
                        `' . COL_I_ACCESS       . '` VARCHAR(20)   NOT NULL DEFAULT \'\',
                        `' . COL_I_TEXT         . '` VARCHAR(2000) NOT NULL DEFAULT \'\',
                        `' . COL_I_FILE         . '` VARCHAR(255)  NOT NULL DEFAULT \'\',
                        `' . COL_I_INSTRUCTIONS . '` VARCHAR(200)  NOT NULL DEFAULT \'\',
                        UNIQUE KEY uq_intro_mystery (`' . COL_I_MYSTERY_ID . '`),
                        CONSTRAINT fk_intro_mystery
                            FOREIGN KEY (`' . COL_I_MYSTERY_ID . '`)
                            REFERENCES `' . TBL_MYSTERY . '` (`' . COL_M_ID . '`)
                            ON UPDATE CASCADE ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ',
            ];
        } else {
            // SQLite — tables are auto-created by config.php, nothing to do here
            $statements = [];
            $done[] = 'SQLite tables are created automatically on first page load — no action needed.';
        }

        foreach ($statements as $table => $sql) {
            try {
                $pdo->exec($sql);
                $done[] = "Table <code>$table</code> created (or already exists).";
            } catch (PDOException $e) {
                $errors[] = "Table <code>$table</code>: " . htmlspecialchars($e->getMessage());
            }
        }
        ?>

        <?php foreach ($done as $msg): ?>
            <div class="notice" style="margin-bottom:0.5rem;"><?= $msg ?></div>
        <?php endforeach; ?>
        <?php foreach ($errors as $msg): ?>
            <div class="error" style="margin-bottom:0.5rem;"><?= $msg ?></div>
        <?php endforeach; ?>

        <?php if (empty($errors)): ?>
            <p style="color:#86efac; margin-top:1rem;">
                Setup complete. <code><?= COL_M_ID ?></code> is an auto-increment primary key
                starting at 1 and will never be 0.
            </p>
        <?php endif; ?>

        <div style="margin-top:1.5rem; display:flex; gap:0.75rem;">
            <a href="setup.php" class="btn btn-secondary">Back</a>
            <a href="admin.php" class="btn">Go to Admin Panel</a>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
