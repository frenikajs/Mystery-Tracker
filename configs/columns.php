<?php
// ─── Column name mappings ──────────────────────────────────────────────────
// Change the values here to match the actual column names in your database.
// The rest of the code uses these constants — nothing else needs to change.

// ── Mystery table columns ──────────────────────────────────────────────────
define('COL_M_ID',     'mysteryID');
define('COL_M_NAME',   'name');
define('COL_M_DESC',   'description');
define('COL_M_CODE',   'mysteryCode');
define('COL_M_PCLUES', 'puzzleClues');
define('COL_M_INTRO',  'hasIntro');

// ── Stories table columns ───────────────────────────────────────────
define('COL_I_ID',           'storyID');
define('COL_I_MYSTERY_ID',   'mysteryID');
define('COL_I_ACCESS',       'accessCode');
define('COL_I_TEXT',         'storyText');
define('COL_I_FILE',         'storyFile');
define('COL_I_INSTRUCTIONS', 'instructions');

// ── Clues table columns ────────────────────────────────────────────────────
define('COL_C_ID',           'clueID');
define('COL_C_ACCESS',       'accessCode');
define('COL_C_MYSTERY_ID',   'mysteryID');
define('COL_C_ORDER',        'clueOrder');
define('COL_C_TEXT',         'clueText');
define('COL_C_FILE',         'clueFile');
define('COL_C_INSTRUCTIONS', 'instructions');

// ── Solutions table columns ───────────────────────────────────────────────
define('COL_S_ID',           'solutionID');
define('COL_S_MYSTERY_ID',   'mysteryID');
define('COL_S_ACCESS',       'accessCode');
define('COL_S_TEXT',         'solutionText');
define('COL_S_FILE',         'solutionFile');
define('COL_S_INSTRUCTIONS', 'instructions');

// ── Hints table columns ────────────────────────────────────────────────────
define('COL_H_ID',         'hintId');
define('COL_H_CLUE_ID',    'clueID');
define('COL_H_MYSTERY_ID', 'mysteryID');
define('COL_H_FILE',       'hintFile');
define('COL_H_TEXT',       'hintText');
define('COL_H_ORDER',      'hintOrder');

// ── Attributes table columns ──────────────────────────────────────────────
define('COL_A_ID',         'attributeID');
define('COL_A_MYSTERY_ID', 'mysteryID');
define('COL_A_CSS',        'css');
define('COL_A_VALUE',      'value');
