<?php
session_start();
require_once 'config.php';


// ─── Simple admin password gate ──────────────────────────────────────────────
$authError = '';
if (!isset($_SESSION['admin_auth'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
        if ($_POST['admin_pw'] === ADMIN_PASSWORD) {
            $_SESSION['admin_auth'] = true;
        } else {
            $authError = 'Incorrect password.';
        }
    }
    if (!isset($_SESSION['admin_auth'])) {
        showLoginPage($authError);
        exit;
    }
}

if (isset($_GET['logout'])) {
    unset($_SESSION['admin_auth']);
    header('Location: admin.php');
    exit;
}

// ─── Helpers ─────────────────────────────────────────────────────────────────
function showLoginPage(string $error): void {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="card" style="margin-top:6rem; text-align:center; max-width:400px;">
        <h2 style="margin-bottom:1.5rem;">Admin Login</h2>
        <form method="POST" action="admin.php">
            <?php /* No usernames here: this clipped field lets Safari match the saved password. */ ?>
            <input type="text" name="username" value="admin" autocomplete="username" tabindex="-1" aria-hidden="true" style="position:absolute;width:1px;height:1px;min-height:0;margin:0;padding:0;border:0;overflow:hidden;clip-path:inset(50%);">
            <div class="form-field" style="margin-bottom:1rem;">
                <input type="password" name="admin_pw" autocomplete="current-password" placeholder="Password" autofocus>
            </div>
            <button type="submit" name="admin_login" value="1">Login</button>
            <?php if ($error): ?>
                <div class="error" style="margin-top:0.8rem;"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
        </form>
    </div>
</body>
</html>
<?php
}

function h(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function isHexColor(string $v): bool {
    return preg_match('/^#[0-9a-fA-F]{3,6}$/', $v) === 1;
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

// ─── File upload helper ───────────────────────────────────────────────────────
function handleFileUpload(string $field, string $prefix = 'clue_'): string {
    if (empty($_FILES[$field]['name'])) return '';
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) return '';

    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed  = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf'];
    if (!in_array($ext, $allowed)) return '';

    $maxSize = 20 * 1024 * 1024; // 20 MB
    if ($file['size'] > $maxSize) return '';

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    $filename = uniqid($prefix, true) . '.' . $ext;
    $dest     = UPLOAD_DIR . $filename;
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        return $filename;
    }
    return '';
}

// ─── Route: are we viewing a specific mystery? ────────────────────────────────
$viewMysteryID = isset($_GET['mysteryID']) ? (int) $_GET['mysteryID'] : 0;

// ─── Process POST actions ─────────────────────────────────────────────────────
$notice    = '';
$formError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo    = getDB();
    $action = $_POST['action'] ?? '';

    // ── AJAX: reorder clues ──────────────────────────────────────────────────
    if ($action === 'save_order') {
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $ids = json_decode($_POST['clueIDs'] ?? '[]', true);
        header('Content-Type: application/json');
        if ($mysteryIDval && is_array($ids)) {
            $stmt = $pdo->prepare(
                'UPDATE ' . TBL_CLUES . ' SET ' . COL_C_ORDER . '=? WHERE ' . COL_C_ID . '=? AND ' . COL_C_MYSTERY_ID . '=?'
            );
            foreach ($ids as $i => $id) {
                $stmt->execute([$i + 1, (int) $id, $mysteryIDval]);
            }
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        exit;
    }

    if ($action === 'save_hint_order') {
        $clueIDval = (int) ($_POST['clueID'] ?? 0);
        $ids = json_decode($_POST['hintIDs'] ?? '[]', true);
        header('Content-Type: application/json');
        if ($clueIDval && is_array($ids)) {
            $stmt = $pdo->prepare(
                'UPDATE ' . TBL_HINTS . ' SET ' . COL_H_ORDER . '=? WHERE ' . COL_H_ID . '=? AND ' . COL_H_CLUE_ID . '=?'
            );
            foreach ($ids as $i => $id) {
                $stmt->execute([$i + 1, (int) $id, $clueIDval]);
            }
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        exit;
    }

    $postMysteryID = (int) ($_POST['mysteryID'] ?? 0);

    // ── gTemp (Mysteries) ────────────────────────────────────────────────────
    if ($action === 'add_mystery') {
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $code   = strtoupper(trim($_POST['mysteryCode'] ?? ''));
        $pClues = isset($_POST['pClues']) ? 1 : 0;

        if ($name === '' || $code === '') {
            $formError = 'Name and Mystery Code are required.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_MYSTERY . ' (' . COL_M_NAME . ',' . COL_M_DESC . ',' . COL_M_CODE . ',' . COL_M_PCLUES . ') VALUES (?,?,?,?)'
                );
                $stmt->execute([$name, $desc, $code, $pClues]);
                $newID = (int) $pdo->lastInsertId();
                redirect('admin.php?mysteryID=' . $newID . '&notice=' . urlencode('Mystery added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'edit_mystery') {
        $id     = (int) ($_POST['mysteryID'] ?? 0);
        $name   = trim($_POST['name'] ?? '');
        $desc   = trim($_POST['description'] ?? '');
        $code   = strtoupper(trim($_POST['mysteryCode'] ?? ''));
        $pClues = isset($_POST['pClues']) ? 1 : 0;

        if ($name === '' || $code === '') {
            $formError = 'Name and Mystery Code are required.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_MYSTERY . ' SET ' . COL_M_NAME . '=?,' . COL_M_DESC . '=?,' . COL_M_CODE . '=?,' . COL_M_PCLUES . '=? WHERE ' . COL_M_ID . '=?'
                );
                $stmt->execute([$name, $desc, $code, $pClues, $id]);
                redirect('admin.php?mysteryID=' . $id . '&notice=' . urlencode('Mystery updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $id;
            }
        }
    }

    if ($action === 'delete_mystery') {
        $id = (int) ($_POST['mysteryID'] ?? 0);
        $pdo->prepare('DELETE FROM ' . TBL_MYSTERY . ' WHERE ' . COL_M_ID . '=?')->execute([$id]);
        redirect('admin.php?notice=' . urlencode('Mystery deleted.'));
    }

    // ── iTemp (Introductions) ────────────────────────────────────────────────
    if ($action === 'add_intro') {
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $introText    = trim($_POST['introText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $introFile    = handleFileUpload('introFile', 'intro_');
        if ($introFile === '' && !empty($_POST['existingFile'])) {
            $introFile = $_POST['existingFile'];
        }

        if ($mysteryIDval === 0) {
            $formError = 'Mystery is required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_INTRODUCTIONS . ' (' . COL_I_MYSTERY_ID . ',' . COL_I_ACCESS . ',' . COL_I_TEXT . ',' . COL_I_FILE . ',' . COL_I_INSTRUCTIONS . ')
                     VALUES (?,?,?,?,?)'
                );
                $stmt->execute([$mysteryIDval, $accessCode, $introText, $introFile, $instructions]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Introduction added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'edit_intro') {
        $introID      = (int) ($_POST['introductionID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $introText    = trim($_POST['introText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $removeFile   = !empty($_POST['removeFile']);
        $introFile    = handleFileUpload('introFile', 'intro_');
        if ($introFile === '') {
            if ($removeFile) {
                $existing = $_POST['existingFile'] ?? '';
                if ($existing !== '') {
                    $path = UPLOAD_DIR . basename($existing);
                    if (file_exists($path)) unlink($path);
                }
                $introFile = '';
            } elseif (!empty($_POST['existingFile'])) {
                $introFile = $_POST['existingFile'];
            }
        }

        if ($mysteryIDval === 0) {
            $formError = 'Mystery is required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_INTRODUCTIONS . ' SET ' . COL_I_ACCESS . '=?,' . COL_I_TEXT . '=?,' . COL_I_FILE . '=?,' . COL_I_INSTRUCTIONS . '=?
                     WHERE ' . COL_I_ID . '=?'
                );
                $stmt->execute([$accessCode, $introText, $introFile, $instructions, $introID]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Introduction updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'delete_intro') {
        $introID      = (int) ($_POST['introductionID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $stmt = $pdo->prepare('SELECT ' . COL_I_FILE . ' FROM ' . TBL_INTRODUCTIONS . ' WHERE ' . COL_I_ID . '=?');
        $stmt->execute([$introID]);
        $row = $stmt->fetch();
        if ($row && $row[COL_I_FILE] !== '') {
            $path = UPLOAD_DIR . basename($row[COL_I_FILE]);
            if (file_exists($path)) unlink($path);
        }
        $pdo->prepare('DELETE FROM ' . TBL_INTRODUCTIONS . ' WHERE ' . COL_I_ID . '=?')->execute([$introID]);
        redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Introduction deleted.'));
    }

    // ── cTemp (Clues) ────────────────────────────────────────────────────────
    if ($action === 'add_clue') {
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $maxStmt = $pdo->prepare('SELECT MAX(' . COL_C_ORDER . ') FROM ' . TBL_CLUES . ' WHERE ' . COL_C_MYSTERY_ID . '=?');
        $maxStmt->execute([$mysteryIDval]);
        $clueOrder    = (int) $maxStmt->fetchColumn() + 1;
        $clueText     = trim($_POST['clueText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $clueFile     = handleFileUpload('clueFile');
        if ($clueFile === '' && !empty($_POST['existingFile'])) {
            $clueFile = $_POST['existingFile'];
        }

        if ($mysteryIDval === 0) {
            $formError = 'Mystery is required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_CLUES . ' (' . COL_C_ACCESS . ',' . COL_C_MYSTERY_ID . ',' . COL_C_ORDER . ',' . COL_C_TEXT . ',' . COL_C_FILE . ',' . COL_C_INSTRUCTIONS . ')
                     VALUES (?,?,?,?,?,?)'
                );
                $stmt->execute([$accessCode, $mysteryIDval, $clueOrder, $clueText, $clueFile, $instructions]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Clue added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'edit_clue') {
        $clueID       = (int) ($_POST['clueID'] ?? 0);
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $clueText     = trim($_POST['clueText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $removeFile   = !empty($_POST['removeFile']);
        $clueFile     = handleFileUpload('clueFile');
        if ($clueFile === '') {
            if ($removeFile) {
                $existing = $_POST['existingFile'] ?? '';
                if ($existing !== '') {
                    $path = UPLOAD_DIR . basename($existing);
                    if (file_exists($path)) unlink($path);
                }
                $clueFile = '';
            } elseif (!empty($_POST['existingFile'])) {
                $clueFile = $_POST['existingFile'];
            }
        }

        if ($mysteryIDval === 0) {
            $formError = 'Mystery is required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_CLUES . ' SET ' . COL_C_ACCESS . '=?,' . COL_C_MYSTERY_ID . '=?,' . COL_C_TEXT . '=?,' . COL_C_FILE . '=?,' . COL_C_INSTRUCTIONS . '=?
                     WHERE ' . COL_C_ID . '=?'
                );
                $stmt->execute([$accessCode, $mysteryIDval, $clueText, $clueFile, $instructions, $clueID]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Clue updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'delete_clue') {
        $clueID       = (int) ($_POST['clueID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $stmt = $pdo->prepare('SELECT ' . COL_C_FILE . ' FROM ' . TBL_CLUES . ' WHERE ' . COL_C_ID . '=?');
        $stmt->execute([$clueID]);
        $row = $stmt->fetch();
        if ($row && $row[COL_C_FILE] !== '') {
            $path = UPLOAD_DIR . basename($row[COL_C_FILE]);
            if (file_exists($path)) unlink($path);
        }
        $pdo->prepare('DELETE FROM ' . TBL_CLUES . ' WHERE ' . COL_C_ID . '=?')->execute([$clueID]);
        redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Clue deleted.'));
    }

    // ── hTemp (Hints) ────────────────────────────────────────────────────────
    if ($action === 'add_hint') {
        $clueIDval    = (int) ($_POST['clueID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $hintText     = trim($_POST['hintText'] ?? '');
        $hintFile     = handleFileUpload('hintFile', 'hint_');
        if ($hintFile === '' && !empty($_POST['existingFile'])) {
            $hintFile = $_POST['existingFile'];
        }
        $maxStmt = $pdo->prepare('SELECT MAX(' . COL_H_ORDER . ') FROM ' . TBL_HINTS . ' WHERE ' . COL_H_CLUE_ID . '=?');
        $maxStmt->execute([$clueIDval]);
        $hintOrder = (int) $maxStmt->fetchColumn() + 1;

        if ($clueIDval === 0 || $mysteryIDval === 0) {
            $formError = 'Clue and Mystery are required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_HINTS . ' (' . COL_H_CLUE_ID . ',' . COL_H_MYSTERY_ID . ',' . COL_H_TEXT . ',' . COL_H_FILE . ',' . COL_H_ORDER . ')
                     VALUES (?,?,?,?,?)'
                );
                $stmt->execute([$clueIDval, $mysteryIDval, $hintText, $hintFile, $hintOrder]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Hint added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'edit_hint') {
        $hintID       = (int) ($_POST['hintID'] ?? 0);
        $clueIDval    = (int) ($_POST['clueID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $hintText     = trim($_POST['hintText'] ?? '');
        $removeFile   = !empty($_POST['removeFile']);
        $hintFile     = handleFileUpload('hintFile', 'hint_');
        if ($hintFile === '') {
            if ($removeFile) {
                $existing = $_POST['existingFile'] ?? '';
                if ($existing !== '') {
                    $path = UPLOAD_DIR . basename($existing);
                    if (file_exists($path)) unlink($path);
                }
                $hintFile = '';
            } elseif (!empty($_POST['existingFile'])) {
                $hintFile = $_POST['existingFile'];
            }
        }

        if ($clueIDval === 0) {
            $formError = 'Clue is required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_HINTS . ' SET ' . COL_H_CLUE_ID . '=?,' . COL_H_MYSTERY_ID . '=?,' . COL_H_TEXT . '=?,' . COL_H_FILE . '=?
                     WHERE ' . COL_H_ID . '=?'
                );
                $stmt->execute([$clueIDval, $mysteryIDval, $hintText, $hintFile, $hintID]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Hint updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'delete_hint') {
        $hintID       = (int) ($_POST['hintID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $stmt = $pdo->prepare('SELECT ' . COL_H_FILE . ' FROM ' . TBL_HINTS . ' WHERE ' . COL_H_ID . '=?');
        $stmt->execute([$hintID]);
        $row = $stmt->fetch();
        if ($row && $row[COL_H_FILE] !== '') {
            $path = UPLOAD_DIR . basename($row[COL_H_FILE]);
            if (file_exists($path)) unlink($path);
        }
        $pdo->prepare('DELETE FROM ' . TBL_HINTS . ' WHERE ' . COL_H_ID . '=?')->execute([$hintID]);
        redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Hint deleted.'));
    }

    // ── sTemp (Solutions) ────────────────────────────────────────────────────
    if ($action === 'add_solution') {
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $solutionText = trim($_POST['solutionText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $solutionFile = handleFileUpload('solutionFile', 'sol_');
        if ($solutionFile === '' && !empty($_POST['existingFile'])) {
            $solutionFile = $_POST['existingFile'];
        }

        if ($mysteryIDval === 0 || $accessCode === '') {
            $formError = 'Mystery and Access Code are required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_SOLUTIONS . ' (' . COL_S_MYSTERY_ID . ',' . COL_S_ACCESS . ',' . COL_S_TEXT . ',' . COL_S_FILE . ',' . COL_S_INSTRUCTIONS . ')
                     VALUES (?,?,?,?,?)'
                );
                $stmt->execute([$mysteryIDval, $accessCode, $solutionText, $solutionFile, $instructions]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Solution added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'edit_solution') {
        $solutionID   = (int) ($_POST['solutionID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $accessCode   = strtoupper(trim($_POST['accessCode'] ?? ''));
        $solutionText = trim($_POST['solutionText'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $removeFile   = !empty($_POST['removeFile']);
        $solutionFile = handleFileUpload('solutionFile', 'sol_');
        if ($solutionFile === '') {
            if ($removeFile) {
                $existing = $_POST['existingFile'] ?? '';
                if ($existing !== '') {
                    $path = UPLOAD_DIR . basename($existing);
                    if (file_exists($path)) unlink($path);
                }
                $solutionFile = '';
            } elseif (!empty($_POST['existingFile'])) {
                $solutionFile = $_POST['existingFile'];
            }
        }

        if ($mysteryIDval === 0 || $accessCode === '') {
            $formError = 'Mystery and Access Code are required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_SOLUTIONS . ' SET ' . COL_S_MYSTERY_ID . '=?,' . COL_S_ACCESS . '=?,' . COL_S_TEXT . '=?,' . COL_S_FILE . '=?,' . COL_S_INSTRUCTIONS . '=?
                     WHERE ' . COL_S_ID . '=?'
                );
                $stmt->execute([$mysteryIDval, $accessCode, $solutionText, $solutionFile, $instructions, $solutionID]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Solution updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'delete_solution') {
        $solutionID   = (int) ($_POST['solutionID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $stmt = $pdo->prepare('SELECT ' . COL_S_FILE . ' FROM ' . TBL_SOLUTIONS . ' WHERE ' . COL_S_ID . '=?');
        $stmt->execute([$solutionID]);
        $row = $stmt->fetch();
        if ($row && $row[COL_S_FILE] !== '') {
            $path = UPLOAD_DIR . basename($row[COL_S_FILE]);
            if (file_exists($path)) unlink($path);
        }
        $pdo->prepare('DELETE FROM ' . TBL_SOLUTIONS . ' WHERE ' . COL_S_ID . '=?')->execute([$solutionID]);
        redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Solution deleted.'));
    }

    // ── aTemp (Attributes) ───────────────────────────────────────────────────
    if ($action === 'add_attribute') {
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $css   = trim($_POST['css'] ?? '');
        $value = trim($_POST['value'] ?? '');

        if ($mysteryIDval === 0 || $css === '') {
            $formError = 'Mystery and CSS property are required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO ' . TBL_ATTRIBUTES . ' (' . COL_A_MYSTERY_ID . ',' . COL_A_CSS . ',' . COL_A_VALUE . ')
                     VALUES (?,?,?)'
                );
                $stmt->execute([$mysteryIDval, $css, $value]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Attribute added successfully.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'edit_attribute') {
        $attrID       = (int) ($_POST['attributeID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $css   = trim($_POST['css'] ?? '');
        $value = trim($_POST['value'] ?? '');

        if ($mysteryIDval === 0 || $css === '') {
            $formError = 'Mystery and CSS property are required.';
            $viewMysteryID = $mysteryIDval;
        } else {
            try {
                $stmt = $pdo->prepare(
                    'UPDATE ' . TBL_ATTRIBUTES . ' SET ' . COL_A_MYSTERY_ID . '=?,' . COL_A_CSS . '=?,' . COL_A_VALUE . '=?
                     WHERE ' . COL_A_ID . '=?'
                );
                $stmt->execute([$mysteryIDval, $css, $value, $attrID]);
                redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Attribute updated.'));
            } catch (PDOException $e) {
                $formError = 'Error: ' . $e->getMessage();
                $viewMysteryID = $mysteryIDval;
            }
        }
    }

    if ($action === 'delete_attribute') {
        $attrID       = (int) ($_POST['attributeID'] ?? 0);
        $mysteryIDval = (int) ($_POST['mysteryID'] ?? 0);
        $pdo->prepare('DELETE FROM ' . TBL_ATTRIBUTES . ' WHERE ' . COL_A_ID . '=?')->execute([$attrID]);
        redirect('admin.php?mysteryID=' . $mysteryIDval . '&notice=' . urlencode('Attribute deleted.'));
    }
}

// ─── GET notice ───────────────────────────────────────────────────────────────
if (!empty($_GET['notice'])) {
    $notice = $_GET['notice'];
}

// ─── Load data ────────────────────────────────────────────────────────────────
$pdo       = getDB();
$mysteries = $pdo->query('SELECT * FROM ' . TBL_MYSTERY . ' ORDER BY ' . COL_M_ID . ' ASC')->fetchAll();

$viewMystery  = null;
$viewClues    = [];
$viewHints    = [];
$viewIntro    = null;
$viewSolution = null;
$viewAttrs    = [];

if ($viewMysteryID) {
    $stmt = $pdo->prepare('SELECT * FROM ' . TBL_MYSTERY . ' WHERE ' . COL_M_ID . '=?');
    $stmt->execute([$viewMysteryID]);
    $viewMystery = $stmt->fetch() ?: null;

    if ($viewMystery) {
        $s = $pdo->prepare('SELECT * FROM ' . TBL_CLUES . ' WHERE ' . COL_C_MYSTERY_ID . '=? ORDER BY ' . COL_C_ORDER . ' ASC');
        $s->execute([$viewMysteryID]);
        $viewClues = $s->fetchAll();

        $clueIDs = array_column($viewClues, COL_C_ID);
        if ($clueIDs) {
            $ph = implode(',', array_fill(0, count($clueIDs), '?'));
            $s  = $pdo->prepare('SELECT * FROM ' . TBL_HINTS . ' WHERE ' . COL_H_CLUE_ID . ' IN (' . $ph . ') ORDER BY ' . COL_H_CLUE_ID . ' ASC, ' . COL_H_ORDER . ' ASC');
            $s->execute($clueIDs);
            $viewHints = $s->fetchAll();
        }

        $s = $pdo->prepare('SELECT * FROM ' . TBL_INTRODUCTIONS . ' WHERE ' . COL_I_MYSTERY_ID . '=?');
        $s->execute([$viewMysteryID]);
        $viewIntro = $s->fetch() ?: null;

        $s = $pdo->prepare('SELECT * FROM ' . TBL_SOLUTIONS . ' WHERE ' . COL_S_MYSTERY_ID . '=?');
        $s->execute([$viewMysteryID]);
        $viewSolution = $s->fetch() ?: null;

        $s = $pdo->prepare('SELECT * FROM ' . TBL_ATTRIBUTES . ' WHERE ' . COL_A_MYSTERY_ID . '=? ORDER BY ' . COL_A_ID . ' ASC');
        $s->execute([$viewMysteryID]);
        $viewAttrs = $s->fetchAll();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="card card-wide">

    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
        <?php if ($viewMystery): ?>
            <div style="display:flex; align-items:center; gap:0.75rem;">
                <a href="admin.php" class="btn btn-secondary" style="font-size:0.85rem;">← Mysteries</a>
                <h2 style="margin:0;"><?= h($viewMystery[COL_M_NAME]) ?> <code style="font-size:0.7em; color:#a78bfa;"><?= h($viewMystery[COL_M_CODE]) ?></code></h2>
            </div>
        <?php else: ?>
            <h2 style="margin:0;">Mysteries</h2>
        <?php endif; ?>
        <div style="display:flex; gap:0.75rem; align-items:center;">
            <a href="index.php" class="btn btn-secondary" style="font-size:0.85rem;">View Site</a>
            <a href="admin.php?logout=1" class="btn btn-danger" style="font-size:0.85rem;">Logout</a>
        </div>
    </div>

    <?php if ($notice): ?>
        <div class="notice"><?= h($notice) ?></div>
    <?php endif; ?>
    <?php if ($formError): ?>
        <div class="error"><?= h($formError) ?></div>
    <?php endif; ?>

<?php if ($viewMystery): ?>

    <!-- ══════════════════════ MYSTERY DETAIL VIEW ════════════════════════════ -->

    <!-- Mystery actions -->
    <div style="display:flex; gap:0.75rem; margin-bottom:1.5rem; flex-wrap:wrap;">
        <button class="btn btn-edit-mystery"
            data-id="<?= (int) $viewMystery[COL_M_ID] ?>"
            data-name="<?= h($viewMystery[COL_M_NAME]) ?>"
            data-code="<?= h($viewMystery[COL_M_CODE]) ?>"
            data-desc="<?= h($viewMystery[COL_M_DESC]) ?>"
            data-pclues="<?= $viewMystery[COL_M_PCLUES] ? '1' : '0' ?>">Edit Mystery</button>
        <form method="POST" action="admin.php" style="display:inline;"
              onsubmit="return confirm('Delete this mystery and ALL its data?')">
            <input type="hidden" name="action" value="delete_mystery">
            <input type="hidden" name="mysteryID" value="<?= (int) $viewMystery[COL_M_ID] ?>">
            <button type="submit" class="btn btn-danger">Delete Mystery</button>
        </form>
    </div>
    <?php if ($viewMystery[COL_M_DESC]): ?>
    <p style="color:#94a3b8; margin-bottom:1.5rem; white-space:pre-wrap;"><?= h($viewMystery[COL_M_DESC]) ?></p>
    <?php endif; ?>

    <hr class="divider">

    <!-- ══ INTRODUCTION ══════════════════════════════════════════════════════ -->
    <h2 style="margin-bottom:0.4rem;">Introduction</h2>
    <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:1rem;">Each mystery can only have one introduction.</p>

    <?php if ($viewIntro): ?>
        <div style="border:1px solid #2e2e4a; border-radius:8px; padding:1rem; margin-bottom:1rem; background:#13131f;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:0.5rem;">
                <div style="flex:1; min-width:0;">
                    <?php if ($viewIntro[COL_I_ACCESS]): ?>
                        <div style="margin-bottom:0.4rem;">
                            <span style="color:#64748b; font-size:0.8rem;">Access Code:</span>
                            <code style="color:#a78bfa;"><?= h($viewIntro[COL_I_ACCESS]) ?></code>
                        </div>
                    <?php endif; ?>
                    <?php if ($viewIntro[COL_I_INSTRUCTIONS]): ?>
                        <div style="color:#64748b; font-size:0.85rem; font-style:italic; margin-bottom:0.4rem;"><?= h($viewIntro[COL_I_INSTRUCTIONS]) ?></div>
                    <?php endif; ?>
                    <?php if ($viewIntro[COL_I_TEXT]): ?>
                        <div style="color:#94a3b8; font-size:0.9rem; white-space:pre-wrap;"><?= h($viewIntro[COL_I_TEXT]) ?></div>
                    <?php endif; ?>
                    <?php if ($viewIntro[COL_I_FILE]): ?>
                        <div style="margin-top:0.4rem;">
                            <a href="<?= h(UPLOAD_WEB . basename($viewIntro[COL_I_FILE])) ?>" target="_blank" style="color:#a78bfa; font-size:0.85rem;">
                                &#128206; <?= h(basename($viewIntro[COL_I_FILE])) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="display:flex; gap:0.5rem; flex-shrink:0;">
                    <button class="btn btn-edit-intro"
                        style="font-size:0.8rem; padding:0.3rem 0.8rem;"
                        data-id="<?= (int) $viewIntro[COL_I_ID] ?>"
                        data-mystery="<?= (int) $viewIntro[COL_I_MYSTERY_ID] ?>"
                        data-access="<?= h($viewIntro[COL_I_ACCESS]) ?>"
                        data-text="<?= h($viewIntro[COL_I_TEXT]) ?>"
                        data-file="<?= h(basename($viewIntro[COL_I_FILE] ?? '')) ?>"
                        data-instructions="<?= h($viewIntro[COL_I_INSTRUCTIONS]) ?>">Edit</button>
                    <form method="POST" action="admin.php" style="display:inline;"
                          onsubmit="return confirm('Delete this introduction?')">
                        <input type="hidden" name="action" value="delete_intro">
                        <input type="hidden" name="introductionID" value="<?= (int) $viewIntro[COL_I_ID] ?>">
                        <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
                        <button type="submit" class="btn btn-danger" style="font-size:0.8rem; padding:0.3rem 0.8rem;">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    <?php else: ?>
        <form method="POST" action="admin.php?mysteryID=<?= $viewMysteryID ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_intro">
            <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
            <div class="form-grid">
                <div class="form-field">
                    <label for="ai_access">Access Code</label>
                    <input type="text" id="ai_access" name="accessCode" maxlength="20" class="code-input">
                </div>
                <div class="form-field">
                    <label for="ai_file">Introduction File (PNG / JPG / PDF)</label>
                    <input type="file" id="ai_file" name="introFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                </div>
                <div class="form-field full">
                    <label for="ai_instructions">Instructions</label>
                    <textarea id="ai_instructions" name="instructions" maxlength="200"></textarea>
                </div>
                <div class="form-field full">
                    <label for="ai_text">Introduction Text</label>
                    <textarea id="ai_text" name="introText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem;">
                <button type="submit">Add Introduction</button>
            </div>
        </form>
    <?php endif; ?>

    <hr class="divider">

    <!-- ══ CLUES ══════════════════════════════════════════════════════════════ -->
    <h2 style="margin-bottom:0.8rem;">Add Clue</h2>

    <form method="POST" action="admin.php?mysteryID=<?= $viewMysteryID ?>" enctype="multipart/form-data">
        <input type="hidden" name="action" value="add_clue">
        <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
        <div class="form-grid">
            <div class="form-field">
                <label for="c_access">Access Code</label>
                <input type="text" id="c_access" name="accessCode" maxlength="10" class="code-input">
            </div>
            <div class="form-field">
                <label for="c_file">Clue File (PNG / JPG / PDF)</label>
                <input type="file" id="c_file" name="clueFile"
                    accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                    style="background:transparent; border:none; padding:0; color:#94a3b8;">
            </div>
            <div class="form-field full">
                <label for="c_instructions">Instructions</label>
                <textarea id="c_instructions" name="instructions" maxlength="1000"></textarea>
            </div>
            <div class="form-field full">
                <label for="c_text">Clue Text</label>
                <textarea id="c_text" name="clueText" maxlength="2000" style="min-height:120px;"></textarea>
            </div>
        </div>
        <div style="margin-top:1.2rem;">
            <button type="submit">Add Clue</button>
        </div>
    </form>

    <hr class="divider">
    <h2 style="margin-bottom:0.5rem;">Clues</h2>
    <?php if ($viewClues): ?>
    <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:0.75rem;">
        Drag to reorder, then click Save Order.
        <button class="btn btn-secondary" id="save-clue-order-btn" style="font-size:0.8rem; padding:0.3rem 0.8rem; margin-left:0.75rem;">Save Order</button>
    </p>
    <ul class="clue-sortable" id="clue-list" style="margin-bottom:1rem;">
        <?php foreach ($viewClues as $i => $c): ?>
        <li class="clue-sort-item" data-id="<?= (int) $c[COL_C_ID] ?>" draggable="true">
            <span class="sort-handle">&#9776;</span>
            <span class="sort-num"><?= $i + 1 ?></span>
            <?php if ($c[COL_C_ACCESS]): ?>
                <span class="sort-code"><?= h($c[COL_C_ACCESS]) ?></span>
                <span style="color:#2e2e4a;">|</span>
            <?php endif; ?>
            <span class="sort-text"><?= h(mb_substr($c[COL_C_TEXT], 0, 80)) ?: '<em style="color:#4a5568;">no text</em>' ?></span>
            <span style="margin-left:auto; display:flex; gap:0.4rem; flex-shrink:0;">
                <button class="btn btn-secondary btn-view-hints"
                    style="font-size:0.75rem; padding:0.2rem 0.6rem;"
                    data-id="<?= (int) $c[COL_C_ID] ?>"
                    data-mystery="<?= $viewMysteryID ?>"
                    data-access="<?= h($c[COL_C_ACCESS]) ?>">Hints</button>
                <button class="btn btn-edit-clue"
                    style="font-size:0.75rem; padding:0.2rem 0.6rem;"
                    data-id="<?= (int) $c[COL_C_ID] ?>"
                    data-access="<?= h($c[COL_C_ACCESS]) ?>"
                    data-mystery="<?= (int) $c[COL_C_MYSTERY_ID] ?>"
                    data-text="<?= h($c[COL_C_TEXT]) ?>"
                    data-file="<?= h(basename($c[COL_C_FILE] ?? '')) ?>"
                    data-instructions="<?= h($c[COL_C_INSTRUCTIONS]) ?>">Edit</button>
                <form method="POST" action="admin.php" style="display:inline;"
                      onsubmit="return confirm('Delete this clue?')">
                    <input type="hidden" name="action" value="delete_clue">
                    <input type="hidden" name="clueID" value="<?= (int) $c[COL_C_ID] ?>">
                    <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
                    <button type="submit" class="btn btn-danger" style="font-size:0.75rem; padding:0.2rem 0.6rem;">Delete</button>
                </form>
            </span>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php else: ?>
        <p style="color:#94a3b8;">No clues yet.</p>
    <?php endif; ?>

    <hr class="divider">

    <!-- ══ SOLUTION ══════════════════════════════════════════════════════════ -->
    <h2 style="margin-bottom:0.4rem;">Solution</h2>
    <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:1rem;">Each mystery can only have one solution.</p>

    <?php if ($viewSolution): ?>
        <div style="border:1px solid #4a3f6b; border-radius:8px; padding:1rem; margin-bottom:1rem; background:#1a1530;">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:0.5rem;">
                <div style="flex:1; min-width:0;">
                    <div style="margin-bottom:0.4rem;">
                        <span style="color:#64748b; font-size:0.8rem;">Access Code:</span>
                        <code style="color:#c4b5fd;"><?= h($viewSolution[COL_S_ACCESS]) ?></code>
                    </div>
                    <?php if ($viewSolution[COL_S_INSTRUCTIONS]): ?>
                        <div style="color:#64748b; font-size:0.85rem; font-style:italic; margin-bottom:0.4rem;"><?= h($viewSolution[COL_S_INSTRUCTIONS]) ?></div>
                    <?php endif; ?>
                    <?php if ($viewSolution[COL_S_TEXT]): ?>
                        <div style="color:#94a3b8; font-size:0.9rem; white-space:pre-wrap;"><?= h($viewSolution[COL_S_TEXT]) ?></div>
                    <?php endif; ?>
                    <?php if ($viewSolution[COL_S_FILE]): ?>
                        <div style="margin-top:0.4rem;">
                            <a href="<?= h(UPLOAD_WEB . basename($viewSolution[COL_S_FILE])) ?>" target="_blank" style="color:#a78bfa; font-size:0.85rem;">
                                &#128206; <?= h(basename($viewSolution[COL_S_FILE])) ?>
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
                <div style="display:flex; gap:0.5rem; flex-shrink:0;">
                    <button class="btn btn-edit-solution"
                        style="font-size:0.8rem; padding:0.3rem 0.8rem;"
                        data-id="<?= (int) $viewSolution[COL_S_ID] ?>"
                        data-mystery="<?= (int) $viewSolution[COL_S_MYSTERY_ID] ?>"
                        data-access="<?= h($viewSolution[COL_S_ACCESS]) ?>"
                        data-text="<?= h($viewSolution[COL_S_TEXT]) ?>"
                        data-file="<?= h(basename($viewSolution[COL_S_FILE] ?? '')) ?>"
                        data-instructions="<?= h($viewSolution[COL_S_INSTRUCTIONS]) ?>">Edit</button>
                    <form method="POST" action="admin.php" style="display:inline;"
                          onsubmit="return confirm('Delete this solution?')">
                        <input type="hidden" name="action" value="delete_solution">
                        <input type="hidden" name="solutionID" value="<?= (int) $viewSolution[COL_S_ID] ?>">
                        <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
                        <button type="submit" class="btn btn-danger" style="font-size:0.8rem; padding:0.3rem 0.8rem;">Delete</button>
                    </form>
                </div>
            </div>
        </div>
    <?php else: ?>
        <form method="POST" action="admin.php?mysteryID=<?= $viewMysteryID ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add_solution">
            <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
            <div class="form-grid">
                <div class="form-field">
                    <label for="as_access">Access Code *</label>
                    <input type="text" id="as_access" name="accessCode" maxlength="20" class="code-input" required>
                </div>
                <div class="form-field">
                    <label for="as_file">Solution File (PNG / JPG / PDF)</label>
                    <input type="file" id="as_file" name="solutionFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                </div>
                <div class="form-field full">
                    <label for="as_instructions">Instructions</label>
                    <textarea id="as_instructions" name="instructions" maxlength="200"></textarea>
                </div>
                <div class="form-field full">
                    <label for="as_text">Solution Text</label>
                    <textarea id="as_text" name="solutionText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem;">
                <button type="submit">Add Solution</button>
            </div>
        </form>
    <?php endif; ?>

    <hr class="divider">

    <!-- ══ ATTRIBUTES ════════════════════════════════════════════════════════ -->
    <h2 style="margin-bottom:0.4rem;">Attributes</h2>
    <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:1rem;">
        CSS property/value pairs applied to the mystery page. Press <kbd style="background:#12122a;border:1px solid #4c4c8a;border-radius:3px;padding:0.1rem 0.4rem;font-family:monospace;">#</kbd> in the Value field to open the color picker.
    </p>

    <form method="POST" action="admin.php?mysteryID=<?= $viewMysteryID ?>">
        <input type="hidden" name="action" value="add_attribute">
        <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
        <div class="form-grid">
            <div class="form-field">
                <label for="aa_css">CSS Property *</label>
                <input type="text" id="aa_css" name="css" maxlength="25"
                       placeholder="e.g. background, color, font-family">
            </div>
            <div class="form-field">
                <label for="aa_value">Value</label>
                <div style="display:flex; align-items:center; gap:0.5rem;">
                    <input type="text" id="aa_value" name="value" maxlength="10"
                           placeholder="#1a1a2e or bold …"
                           oninput="syncSwatch(this, document.getElementById('aa_swatch'))">
                    <input type="color" id="aa_color_picker" tabindex="-1"
                           style="opacity:0;width:1px;height:1px;padding:0;border:0;position:absolute;pointer-events:none;">
                    <span id="aa_swatch" class="color-swatch" style="display:none;"></span>
                </div>
            </div>
        </div>
        <div style="margin-top:1.2rem;">
            <button type="submit">Add Attribute</button>
        </div>
    </form>

    <?php if ($viewAttrs): ?>
    <table style="margin-top:1rem;">
        <thead>
            <tr>
                <th>CSS Property</th>
                <th>Value</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($viewAttrs as $a): ?>
            <tr>
                <td><code><?= h($a[COL_A_CSS]) ?></code></td>
                <td>
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        <?php if (isHexColor($a[COL_A_VALUE])): ?>
                            <span class="color-swatch" style="background:<?= h($a[COL_A_VALUE]) ?>; display:inline-block;"></span>
                        <?php endif; ?>
                        <?= h($a[COL_A_VALUE]) ?>
                    </div>
                </td>
                <td style="white-space:nowrap;">
                    <button class="btn btn-edit-attribute"
                        style="font-size:0.8rem; padding:0.3rem 0.8rem;"
                        data-id="<?= (int) $a[COL_A_ID] ?>"
                        data-mystery="<?= (int) $a[COL_A_MYSTERY_ID] ?>"
                        data-css="<?= h($a[COL_A_CSS]) ?>"
                        data-value="<?= h($a[COL_A_VALUE]) ?>">Edit</button>
                    &nbsp;
                    <form method="POST" action="admin.php" style="display:inline;"
                          onsubmit="return confirm('Delete this attribute?')">
                        <input type="hidden" name="action" value="delete_attribute">
                        <input type="hidden" name="attributeID" value="<?= (int) $a[COL_A_ID] ?>">
                        <input type="hidden" name="mysteryID" value="<?= $viewMysteryID ?>">
                        <button type="submit" class="btn btn-danger"
                            style="font-size:0.8rem; padding:0.3rem 0.8rem;">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="color:#94a3b8; margin-top:0.75rem;">No attributes yet.</p>
    <?php endif; ?>

<?php else: ?>

    <!-- ══════════════════════ MYSTERIES LIST ════════════════════════════════ -->

    <h2 style="margin-bottom:0.8rem;">Add Mystery</h2>

    <form method="POST" action="admin.php">
        <input type="hidden" name="action" value="add_mystery">
        <div class="form-grid">
            <div class="form-field">
                <label for="m_name">Name *</label>
                <input type="text" id="m_name" name="name" maxlength="250" required>
            </div>
            <div class="form-field">
                <label for="m_code">Mystery Code *</label>
                <input type="text" id="m_code" name="mysteryCode" maxlength="10" class="code-input" required>
            </div>
            <div class="form-field full">
                <label for="m_desc">Description</label>
                <textarea id="m_desc" name="description" maxlength="2000"></textarea>
            </div>
            <div class="form-field" style="flex-direction:row; align-items:center; gap:0.6rem;">
                <label for="m_pclues" style="text-transform:none; font-size:1rem;">Has Clues?</label>
                <input type="checkbox" id="m_pclues" name="pClues" value="1">
            </div>
        </div>
        <div style="margin-top:1.2rem;">
            <button type="submit">Add Mystery</button>
        </div>
    </form>

    <hr class="divider">
    <h2>All Mysteries</h2>

    <?php if ($mysteries): ?>
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th>Code</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($mysteries as $m): ?>
            <tr>
                <td><?= h($m[COL_M_NAME]) ?></td>
                <td><code><?= h($m[COL_M_CODE]) ?></code></td>
                <td style="white-space:nowrap;">
                    <a href="admin.php?mysteryID=<?= (int) $m[COL_M_ID] ?>"
                       class="btn" style="font-size:0.8rem; padding:0.3rem 0.8rem;">Open</a>
                    &nbsp;
                    <button class="btn btn-edit-mystery"
                        style="font-size:0.8rem; padding:0.3rem 0.8rem;"
                        data-id="<?= (int) $m[COL_M_ID] ?>"
                        data-name="<?= h($m[COL_M_NAME]) ?>"
                        data-code="<?= h($m[COL_M_CODE]) ?>"
                        data-desc="<?= h($m[COL_M_DESC]) ?>"
                        data-pclues="<?= $m[COL_M_PCLUES] ? '1' : '0' ?>">Edit</button>
                    &nbsp;
                    <form method="POST" action="admin.php" style="display:inline;"
                          onsubmit="return confirm('Delete this mystery and all its data?')">
                        <input type="hidden" name="action" value="delete_mystery">
                        <input type="hidden" name="mysteryID" value="<?= (int) $m[COL_M_ID] ?>">
                        <button type="submit" class="btn btn-danger"
                            style="font-size:0.8rem; padding:0.3rem 0.8rem;">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p style="color:#94a3b8;">No mysteries yet.</p>
    <?php endif; ?>

<?php endif; ?>

</div>

<!-- ══════════════════════ EDIT MYSTERY MODAL ═══════════════════════════ -->
<div id="modal-mystery" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Mystery</h2>
            <button class="modal-close" onclick="closeModal('modal-mystery')">&times;</button>
        </div>
        <form method="POST" action="admin.php">
            <input type="hidden" name="action" value="edit_mystery">
            <input type="hidden" name="mysteryID" id="em_id">
            <div class="form-grid">
                <div class="form-field">
                    <label for="em_name">Name *</label>
                    <input type="text" id="em_name" name="name" maxlength="250" required>
                </div>
                <div class="form-field">
                    <label for="em_code">Mystery Code *</label>
                    <input type="text" id="em_code" name="mysteryCode" maxlength="10" class="code-input" required>
                </div>
                <div class="form-field full">
                    <label for="em_desc">Description</label>
                    <textarea id="em_desc" name="description" maxlength="2000"></textarea>
                </div>
                <div class="form-field" style="flex-direction:row; align-items:center; gap:0.6rem;">
                    <label for="em_pclues" style="text-transform:none; font-size:1rem;">Has Puzzle Clues?</label>
                    <input type="checkbox" id="em_pclues" name="pClues" value="1">
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Mystery</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-mystery')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ EDIT INTRODUCTION MODAL ══════════════════════ -->
<div id="modal-intro" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Introduction</h2>
            <button class="modal-close" onclick="closeModal('modal-intro')">&times;</button>
        </div>
        <form method="POST" action="admin.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_intro">
            <input type="hidden" name="introductionID" id="ei_id">
            <input type="hidden" name="mysteryID" id="ei_mystery">
            <input type="hidden" name="existingFile" id="ei_existing_file">
            <div class="form-grid">
                <div class="form-field">
                    <label for="ei_access">Access Code</label>
                    <input type="text" id="ei_access" name="accessCode" maxlength="20" class="code-input">
                </div>
                <div class="form-field">
                    <label for="ei_file">Introduction File (PNG / JPG / PDF)</label>
                    <input type="file" id="ei_file" name="introFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                    <small id="ei_file_label" style="color:#94a3b8; display:none;"></small>
                    <label id="ei_remove_wrap" style="display:none; flex-direction:row; align-items:center; gap:0.5rem; margin-top:0.3rem; cursor:pointer;">
                        <input type="checkbox" name="removeFile" id="ei_remove_file" value="1">
                        <span style="color:#f87171; font-size:0.85rem; text-transform:none; font-weight:400;">Remove current file</span>
                    </label>
                </div>
                <div class="form-field full">
                    <label for="ei_instructions">Instructions</label>
                    <textarea id="ei_instructions" name="instructions" maxlength="200"></textarea>
                </div>
                <div class="form-field full">
                    <label for="ei_text">Introduction Text</label>
                    <textarea id="ei_text" name="introText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Introduction</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-intro')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ EDIT CLUE MODAL ══════════════════════════════ -->
<div id="modal-clue" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Clue</h2>
            <button class="modal-close" onclick="closeModal('modal-clue')">&times;</button>
        </div>
        <form method="POST" action="admin.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_clue">
            <input type="hidden" name="clueID" id="ec_id">
            <input type="hidden" name="mysteryID" id="ec_mystery">
            <input type="hidden" name="existingFile" id="ec_existing_file">
            <div class="form-grid">
                <div class="form-field">
                    <label for="ec_access">Access Code</label>
                    <input type="text" id="ec_access" name="accessCode" maxlength="10" class="code-input">
                </div>
                <div class="form-field">
                    <label for="ec_file">Clue File (PNG / JPG / PDF)</label>
                    <input type="file" id="ec_file" name="clueFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                    <small id="ec_file_label" style="color:#94a3b8; display:none;"></small>
                    <label id="ec_remove_wrap" style="display:none; flex-direction:row; align-items:center; gap:0.5rem; margin-top:0.3rem; cursor:pointer;">
                        <input type="checkbox" name="removeFile" id="ec_remove_file" value="1">
                        <span style="color:#f87171; font-size:0.85rem; text-transform:none; font-weight:400;">Remove current file</span>
                    </label>
                </div>
                <div class="form-field full">
                    <label for="ec_instructions">Instructions</label>
                    <textarea id="ec_instructions" name="instructions" maxlength="1000"></textarea>
                </div>
                <div class="form-field full">
                    <label for="ec_text">Clue Text</label>
                    <textarea id="ec_text" name="clueText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Clue</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-clue')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ VIEW / MANAGE HINTS MODAL ════════════════════ -->
<div id="modal-view-hints" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 id="vh_title" style="margin:0;"></h2>
            <button class="modal-close" onclick="closeModal('modal-view-hints')">&times;</button>
        </div>
        <p style="color:#94a3b8; font-size:0.85rem; margin-top:0.5rem;">Drag to reorder, then click Save Order.</p>
        <div id="vh_body" style="margin-top:0.75rem;"></div>
        <div id="vh_footer" style="margin-top:1rem; display:none;">
            <button class="btn" id="vh_save_btn">Save Order</button>
        </div>
        <hr class="divider" style="margin:1.25rem 0;">
        <h3 style="margin-bottom:0.75rem; font-size:1rem; color:#e2e8f0;">Add Hint</h3>
        <form method="POST" action="admin.php" enctype="multipart/form-data" id="add-hint-form">
            <input type="hidden" name="action" value="add_hint">
            <input type="hidden" name="mysteryID" id="vh_mystery_id">
            <input type="hidden" name="clueID" id="vh_clue_id">
            <div class="form-grid">
                <div class="form-field">
                    <label for="vh_hint_file">Hint File (PNG / JPG / PDF)</label>
                    <input type="file" id="vh_hint_file" name="hintFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                </div>
                <div class="form-field full">
                    <label for="vh_hint_text">Hint Text</label>
                    <textarea id="vh_hint_text" name="hintText" maxlength="2000" style="min-height:100px;"></textarea>
                </div>
            </div>
            <div style="margin-top:0.75rem;">
                <button type="submit">Add Hint</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ EDIT HINT MODAL ══════════════════════════════ -->
<div id="modal-hint" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Hint</h2>
            <button class="modal-close" onclick="closeModal('modal-hint')">&times;</button>
        </div>
        <form method="POST" action="admin.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_hint">
            <input type="hidden" name="hintID" id="eh_id">
            <input type="hidden" name="clueID" id="eh_clue">
            <input type="hidden" name="mysteryID" id="eh_mystery">
            <input type="hidden" name="existingFile" id="eh_existing_file">
            <div class="form-grid">
                <div class="form-field">
                    <label for="eh_file">Hint File (PNG / JPG / PDF)</label>
                    <input type="file" id="eh_file" name="hintFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                    <small id="eh_file_label" style="color:#94a3b8; display:none;"></small>
                    <label id="eh_remove_wrap" style="display:none; flex-direction:row; align-items:center; gap:0.5rem; margin-top:0.3rem; cursor:pointer;">
                        <input type="checkbox" name="removeFile" id="eh_remove_file" value="1">
                        <span style="color:#f87171; font-size:0.85rem; text-transform:none; font-weight:400;">Remove current file</span>
                    </label>
                </div>
                <div class="form-field full">
                    <label for="eh_text">Hint Text</label>
                    <textarea id="eh_text" name="hintText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Hint</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-hint')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ EDIT SOLUTION MODAL ══════════════════════════ -->
<div id="modal-solution" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Solution</h2>
            <button class="modal-close" onclick="closeModal('modal-solution')">&times;</button>
        </div>
        <form method="POST" action="admin.php" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit_solution">
            <input type="hidden" name="solutionID" id="es_id">
            <input type="hidden" name="mysteryID" id="es_mystery">
            <input type="hidden" name="existingFile" id="es_existing_file">
            <div class="form-grid">
                <div class="form-field">
                    <label for="es_access">Access Code *</label>
                    <input type="text" id="es_access" name="accessCode" maxlength="20" class="code-input" required>
                </div>
                <div class="form-field">
                    <label for="es_file">Solution File (PNG / JPG / PDF)</label>
                    <input type="file" id="es_file" name="solutionFile"
                        accept=".png,.jpg,.jpeg,.gif,.webp,.pdf"
                        style="background:transparent; border:none; padding:0; color:#94a3b8;">
                    <small id="es_file_label" style="color:#94a3b8; display:none;"></small>
                    <label id="es_remove_wrap" style="display:none; flex-direction:row; align-items:center; gap:0.5rem; margin-top:0.3rem; cursor:pointer;">
                        <input type="checkbox" name="removeFile" id="es_remove_file" value="1">
                        <span style="color:#f87171; font-size:0.85rem; text-transform:none; font-weight:400;">Remove current file</span>
                    </label>
                </div>
                <div class="form-field full">
                    <label for="es_instructions">Instructions</label>
                    <textarea id="es_instructions" name="instructions" maxlength="200"></textarea>
                </div>
                <div class="form-field full">
                    <label for="es_text">Solution Text</label>
                    <textarea id="es_text" name="solutionText" maxlength="2000" style="min-height:120px;"></textarea>
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Solution</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-solution')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<!-- ══════════════════════ EDIT ATTRIBUTE MODAL ═════════════════════════ -->
<div id="modal-attribute" class="modal-overlay">
    <div class="modal-box" style="max-width:520px;">
        <div class="modal-header">
            <h2 style="margin:0;">Edit Attribute</h2>
            <button class="modal-close" onclick="closeModal('modal-attribute')">&times;</button>
        </div>
        <p style="color:#94a3b8; font-size:0.85rem; margin-bottom:1rem;">
            Press <kbd style="background:#12122a;border:1px solid #4c4c8a;border-radius:3px;padding:0.1rem 0.4rem;font-family:monospace;">#</kbd> in the Value field to open the color picker.
        </p>
        <form method="POST" action="admin.php">
            <input type="hidden" name="action" value="edit_attribute">
            <input type="hidden" name="attributeID" id="ea_id">
            <input type="hidden" name="mysteryID" id="ea_mystery">
            <div class="form-grid">
                <div class="form-field">
                    <label for="ea_css">CSS Property *</label>
                    <input type="text" id="ea_css" name="css" maxlength="25"
                           placeholder="e.g. background, color">
                </div>
                <div class="form-field full">
                    <label for="ea_value">Value</label>
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        <input type="text" id="ea_value" name="value" maxlength="10"
                               placeholder="#1a1a2e or bold …"
                               oninput="syncSwatch(this, document.getElementById('ea_swatch'))">
                        <input type="color" id="ea_color_picker" tabindex="-1"
                               style="opacity:0;width:1px;height:1px;padding:0;border:0;position:absolute;pointer-events:none;">
                        <span id="ea_swatch" class="color-swatch" style="display:none;"></span>
                    </div>
                </div>
            </div>
            <div style="margin-top:1.2rem; display:flex; gap:0.75rem;">
                <button type="submit">Update Attribute</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('modal-attribute')">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
const viewMysteryID = <?= $viewMysteryID ?>;

const allClues = <?= json_encode(array_map(function($c) {
    return [
        'id'         => (int) $c[COL_C_ID],
        'mysteryID'  => (int) $c[COL_C_MYSTERY_ID],
        'order'      => (int) $c[COL_C_ORDER],
        'accessCode' => $c[COL_C_ACCESS],
        'clueText'   => $c[COL_C_TEXT],
    ];
}, $viewClues)) ?>;

const allHints = <?= json_encode(array_map(function($h) {
    return [
        'id'        => (int) $h[COL_H_ID],
        'clueID'    => (int) $h[COL_H_CLUE_ID],
        'mysteryID' => (int) $h[COL_H_MYSTERY_ID],
        'order'     => (int) $h[COL_H_ORDER],
        'hintText'  => $h[COL_H_TEXT],
        'hintFile'  => basename($h[COL_H_FILE] ?? ''),
    ];
}, $viewHints)) ?>;

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}

document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', e => {
        if (e.target === overlay) closeModal(overlay.id);
    });
});

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay.open').forEach(m => m.classList.remove('open'));
    }
});

// ── Mystery edit buttons ──────────────────────────────────────────────────
document.querySelectorAll('.btn-edit-mystery').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('em_id').value       = btn.dataset.id;
        document.getElementById('em_name').value     = btn.dataset.name;
        document.getElementById('em_code').value     = btn.dataset.code;
        document.getElementById('em_desc').value     = btn.dataset.desc;
        document.getElementById('em_pclues').checked = btn.dataset.pclues === '1';
        document.getElementById('modal-mystery').classList.add('open');
    });
});

// ── Introduction edit buttons ─────────────────────────────────────────────
document.querySelectorAll('.btn-edit-intro').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('ei_id').value            = btn.dataset.id;
        document.getElementById('ei_mystery').value       = btn.dataset.mystery;
        document.getElementById('ei_access').value        = btn.dataset.access;
        document.getElementById('ei_instructions').value  = btn.dataset.instructions;
        document.getElementById('ei_text').value          = btn.dataset.text;
        document.getElementById('ei_existing_file').value = btn.dataset.file;

        const fileLabel   = document.getElementById('ei_file_label');
        const removeWrap  = document.getElementById('ei_remove_wrap');
        const removeCheck = document.getElementById('ei_remove_file');
        removeCheck.checked = false;
        if (btn.dataset.file) {
            fileLabel.textContent    = 'Current: ' + btn.dataset.file + ' (upload to replace)';
            fileLabel.style.display  = 'block';
            removeWrap.style.display = 'flex';
        } else {
            fileLabel.style.display  = 'none';
            removeWrap.style.display = 'none';
        }

        document.getElementById('modal-intro').classList.add('open');
    });
});

// ── Clue edit buttons ─────────────────────────────────────────────────────
document.querySelectorAll('.btn-edit-clue').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('ec_id').value            = btn.dataset.id;
        document.getElementById('ec_mystery').value       = btn.dataset.mystery;
        document.getElementById('ec_access').value        = btn.dataset.access;
        document.getElementById('ec_instructions').value  = btn.dataset.instructions;
        document.getElementById('ec_text').value          = btn.dataset.text;
        document.getElementById('ec_existing_file').value = btn.dataset.file;

        const fileLabel   = document.getElementById('ec_file_label');
        const removeWrap  = document.getElementById('ec_remove_wrap');
        const removeCheck = document.getElementById('ec_remove_file');
        removeCheck.checked = false;
        if (btn.dataset.file) {
            fileLabel.textContent   = 'Current: ' + btn.dataset.file + ' (upload to replace)';
            fileLabel.style.display = 'block';
            removeWrap.style.display = 'flex';
        } else {
            fileLabel.style.display  = 'none';
            removeWrap.style.display = 'none';
        }

        document.getElementById('modal-clue').classList.add('open');
    });
});

// ── Solution edit buttons ─────────────────────────────────────────────────
document.querySelectorAll('.btn-edit-solution').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('es_id').value            = btn.dataset.id;
        document.getElementById('es_mystery').value       = btn.dataset.mystery;
        document.getElementById('es_access').value        = btn.dataset.access;
        document.getElementById('es_instructions').value  = btn.dataset.instructions;
        document.getElementById('es_text').value          = btn.dataset.text;
        document.getElementById('es_existing_file').value = btn.dataset.file;

        const fileLabel   = document.getElementById('es_file_label');
        const removeWrap  = document.getElementById('es_remove_wrap');
        const removeCheck = document.getElementById('es_remove_file');
        removeCheck.checked = false;
        if (btn.dataset.file) {
            fileLabel.textContent    = 'Current: ' + btn.dataset.file + ' (upload to replace)';
            fileLabel.style.display  = 'block';
            removeWrap.style.display = 'flex';
        } else {
            fileLabel.style.display  = 'none';
            removeWrap.style.display = 'none';
        }

        document.getElementById('modal-solution').classList.add('open');
    });
});

// ── Attribute edit buttons ────────────────────────────────────────────────
document.querySelectorAll('.btn-edit-attribute').forEach(btn => {
    btn.addEventListener('click', () => {
        document.getElementById('ea_id').value      = btn.dataset.id;
        document.getElementById('ea_mystery').value = btn.dataset.mystery;
        document.getElementById('ea_css').value     = btn.dataset.css;
        document.getElementById('ea_value').value   = btn.dataset.value;

        const swatch = document.getElementById('ea_swatch');
        if (isHexColor(btn.dataset.value)) {
            swatch.style.backgroundColor = btn.dataset.value;
            swatch.style.display = 'inline-block';
        } else {
            swatch.style.display = 'none';
        }

        document.getElementById('modal-attribute').classList.add('open');
    });
});

// ── Inline clue drag-to-reorder (detail page) ─────────────────────────────
let dragSrc = null;

function updateNums(list) {
    list.querySelectorAll('.sort-num').forEach((el, i) => el.textContent = i + 1);
}

(function attachInlineDrag() {
    const list = document.getElementById('clue-list');
    if (!list) return;

    let placeholder = null;

    list.querySelectorAll('.clue-sort-item').forEach(item => {
        item.addEventListener('dragstart', e => {
            dragSrc = item;
            e.dataTransfer.effectAllowed = 'move';
            placeholder = document.createElement('li');
            placeholder.className = 'clue-sort-placeholder';
            placeholder.style.height = item.offsetHeight + 'px';
            requestAnimationFrame(() => item.classList.add('dragging'));
        });
        item.addEventListener('dragend', () => {
            item.classList.remove('dragging');
            if (placeholder) { placeholder.replaceWith(item); placeholder = null; }
            updateNums(list);
            dragSrc = null;
        });
    });

    list.addEventListener('dragover', e => {
        e.preventDefault();
        if (!dragSrc || !placeholder) return;
        const target = e.target.closest('.clue-sort-item');
        if (!target || target === dragSrc) return;
        const rect = target.getBoundingClientRect();
        if (e.clientY < rect.top + rect.height / 2) target.before(placeholder);
        else target.after(placeholder);
    });

    const saveBtn = document.getElementById('save-clue-order-btn');
    if (!saveBtn) return;
    saveBtn.addEventListener('click', () => {
        const ids = [...list.querySelectorAll('.clue-sort-item')].map(li => li.dataset.id);
        saveBtn.disabled    = true;
        saveBtn.textContent = 'Saving…';
        fetch('admin.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({action: 'save_order', mysteryID: viewMysteryID, clueIDs: JSON.stringify(ids)})
        })
        .then(r => r.json())
        .then(data => {
            saveBtn.disabled    = false;
            saveBtn.textContent = data.ok ? 'Saved!' : 'Error';
            setTimeout(() => saveBtn.textContent = 'Save Order', 2000);
        })
        .catch(() => {
            saveBtn.disabled    = false;
            saveBtn.textContent = 'Error';
            setTimeout(() => saveBtn.textContent = 'Save Order', 2000);
        });
    });
})();

// ── View / Manage Hints modal ─────────────────────────────────────────────
let vhClueID    = null;
let vhMysteryID = null;
let vhDragSrc   = null;

function openEditHintModal(id, clue, mystery, text, file) {
    document.getElementById('eh_id').value            = id;
    document.getElementById('eh_clue').value          = clue;
    document.getElementById('eh_mystery').value       = mystery;
    document.getElementById('eh_text').value          = text;
    document.getElementById('eh_existing_file').value = file;

    const fileLabel   = document.getElementById('eh_file_label');
    const removeWrap  = document.getElementById('eh_remove_wrap');
    const removeCheck = document.getElementById('eh_remove_file');
    removeCheck.checked = false;
    if (file) {
        fileLabel.textContent    = 'Current: ' + file + ' (upload to replace)';
        fileLabel.style.display  = 'block';
        removeWrap.style.display = 'flex';
    } else {
        fileLabel.style.display  = 'none';
        removeWrap.style.display = 'none';
    }

    document.getElementById('modal-hint').classList.add('open');
}

function attachHintDrag(list) {
    let placeholder = null;

    list.querySelectorAll('.clue-sort-item').forEach(item => {
        item.addEventListener('dragstart', e => {
            vhDragSrc = item;
            e.dataTransfer.effectAllowed = 'move';
            placeholder = document.createElement('li');
            placeholder.className = 'clue-sort-placeholder';
            placeholder.style.height = item.offsetHeight + 'px';
            requestAnimationFrame(() => item.classList.add('dragging'));
        });
        item.addEventListener('dragend', () => {
            item.classList.remove('dragging');
            if (placeholder) { placeholder.replaceWith(item); placeholder = null; }
            updateNums(list);
            vhDragSrc = null;
        });
    });

    list.addEventListener('dragover', e => {
        e.preventDefault();
        if (!vhDragSrc || !placeholder) return;
        const target = e.target.closest('.clue-sort-item');
        if (!target || target === vhDragSrc) return;
        const rect = target.getBoundingClientRect();
        if (e.clientY < rect.top + rect.height / 2) target.before(placeholder);
        else target.after(placeholder);
    });
}

document.querySelectorAll('.btn-view-hints').forEach(btn => {
    btn.addEventListener('click', () => {
        vhClueID    = parseInt(btn.dataset.id);
        vhMysteryID = parseInt(btn.dataset.mystery);

        document.getElementById('vh_mystery_id').value = vhMysteryID;
        document.getElementById('vh_clue_id').value    = vhClueID;
        document.getElementById('vh_hint_text').value  = '';
        document.getElementById('vh_hint_file').value  = '';

        const hints = allHints.filter(h => h.clueID === vhClueID).sort((a, b) => a.order - b.order);
        document.getElementById('vh_title').textContent = (btn.dataset.access || 'Clue ' + vhClueID) + ' — Hints';

        const body   = document.getElementById('vh_body');
        const footer = document.getElementById('vh_footer');

        if (hints.length === 0) {
            body.innerHTML       = '<p style="color:#94a3b8;">No hints for this clue yet.</p>';
            footer.style.display = 'none';
        } else {
            let html = '<ul class="clue-sortable" id="vh_list">';
            hints.forEach((h, i) => {
                const text    = escHtml(h.hintText.substring(0, 80)) || '<em style="color:#4a5568;">no text</em>';
                const fileTag = h.hintFile ? ` <span style="color:#a78bfa;" title="${escHtml(h.hintFile)}">&#128206;</span>` : '';
                const safeText = h.hintText.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
                const safeFile = h.hintFile.replace(/\\/g,'\\\\').replace(/'/g,"\\'");
                html += `<li class="clue-sort-item" data-id="${h.id}" draggable="true">
                    <span class="sort-handle">&#9776;</span>
                    <span class="sort-num">${i + 1}</span>
                    <span class="sort-text">${text}${fileTag}</span>
                    <span style="margin-left:auto; display:flex; gap:0.4rem; flex-shrink:0;">
                        <button class="btn btn-secondary" style="font-size:0.75rem; padding:0.2rem 0.6rem;"
                            onclick="openEditHintModal(${h.id},${h.clueID},${h.mysteryID},'${safeText}','${safeFile}')">Edit</button>
                        <form method="POST" action="admin.php" style="display:inline;" onsubmit="return confirm('Delete this hint?')">
                            <input type="hidden" name="action" value="delete_hint">
                            <input type="hidden" name="hintID" value="${h.id}">
                            <input type="hidden" name="mysteryID" value="${h.mysteryID}">
                            <button type="submit" class="btn btn-danger" style="font-size:0.75rem; padding:0.2rem 0.6rem;">Delete</button>
                        </form>
                    </span>
                </li>`;
            });
            html += '</ul>';
            body.innerHTML = html;
            attachHintDrag(document.getElementById('vh_list'));
            footer.style.display = 'block';
        }

        document.getElementById('vh_save_btn').textContent = 'Save Order';
        document.getElementById('vh_save_btn').disabled    = false;
        document.getElementById('modal-view-hints').classList.add('open');
    });
});

document.getElementById('vh_save_btn').addEventListener('click', () => {
    const list = document.getElementById('vh_list');
    if (!list) return;
    const ids = [...list.querySelectorAll('.clue-sort-item')].map(li => li.dataset.id);
    const btn = document.getElementById('vh_save_btn');

    btn.disabled    = true;
    btn.textContent = 'Saving…';

    fetch('admin.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action: 'save_hint_order', clueID: vhClueID, hintIDs: JSON.stringify(ids)})
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled    = false;
        btn.textContent = data.ok ? 'Saved!' : 'Error';
        setTimeout(() => btn.textContent = 'Save Order', 2000);
    })
    .catch(() => {
        btn.disabled    = false;
        btn.textContent = 'Error';
        setTimeout(() => btn.textContent = 'Save Order', 2000);
    });
});

// ── Attributes: color picker & swatch helpers ─────────────────────────────
function isHexColor(val) {
    return /^#[0-9a-fA-F]{3,6}$/.test(val);
}

function syncSwatch(input, swatch) {
    if (!swatch) return;
    if (isHexColor(input.value)) {
        swatch.style.backgroundColor = input.value;
        swatch.style.display = 'inline-block';
    } else {
        swatch.style.display = 'none';
    }
}

function attachAttrColorPicker(textInputId, pickerInputId, swatchId) {
    const textInput = document.getElementById(textInputId);
    const picker    = document.getElementById(pickerInputId);
    const swatch    = document.getElementById(swatchId);
    if (!textInput || !picker || !swatch) return;

    syncSwatch(textInput, swatch);

    textInput.addEventListener('keydown', function(e) {
        if (e.key === '#') {
            e.preventDefault();
            this.value = '';
            picker.value = '#000000';
            picker.style.position = 'absolute';
            picker.style.left     = this.getBoundingClientRect().left + 'px';
            picker.style.top      = (this.getBoundingClientRect().bottom + window.scrollY) + 'px';
            picker.click();
        }
    });

    textInput.addEventListener('input', function() {
        syncSwatch(this, swatch);
    });

    picker.addEventListener('input', function() {
        textInput.value = this.value;
        swatch.style.backgroundColor = this.value;
        swatch.style.display = 'inline-block';
    });
}

attachAttrColorPicker('aa_value', 'aa_color_picker', 'aa_swatch');
attachAttrColorPicker('ea_value', 'ea_color_picker', 'ea_swatch');
</script>

</body>
</html>
