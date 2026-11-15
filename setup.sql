-- This file is for REFERENCE ONLY.
-- When using SQLite (the default), tables are created automatically on first run.
-- Only needed if you switch DB_MODE to 'mysql' in config.php.

CREATE TABLE IF NOT EXISTS gTemp (
    mysteryID   INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(250)  NOT NULL DEFAULT '',
    description VARCHAR(2000) NOT NULL DEFAULT '',
    mysteryCode VARCHAR(10)   NOT NULL UNIQUE,
    pClues      BOOLEAN       NOT NULL DEFAULT FALSE
);

CREATE TABLE IF NOT EXISTS cTemp (
    clueID       INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
    accessCode   VARCHAR(10)   NOT NULL UNIQUE,
    mysteryID    INT           NOT NULL,
    clueOrder    INT           NOT NULL DEFAULT 0,
    clueText     VARCHAR(2000) NOT NULL DEFAULT '',
    clueFile     VARCHAR(255)  NOT NULL DEFAULT '',
    instructions VARCHAR(1000) NOT NULL DEFAULT '',
    CONSTRAINT fk_mystery FOREIGN KEY (mysteryID) REFERENCES gTemp(mysteryID)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS hTemp (
    hintId    INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
    clueID    INT           NOT NULL,
    mysteryId INT           NOT NULL,
    hintFile  VARCHAR(255)  NOT NULL DEFAULT '',
    hintText  VARCHAR(2000) NOT NULL DEFAULT '',
    hintOrder INT           NOT NULL DEFAULT 0,
    CONSTRAINT fk_hint_clue FOREIGN KEY (clueID) REFERENCES cTemp(clueID)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sTemp (
    solutionID   INT           NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mysteryID    INT           NOT NULL UNIQUE,
    accessCode   VARCHAR(20)   NOT NULL DEFAULT '',
    solutionText VARCHAR(2000) NOT NULL DEFAULT '',
    solutionFile VARCHAR(255)  NOT NULL DEFAULT '',
    instructions VARCHAR(200)  NOT NULL DEFAULT '',
    CONSTRAINT fk_solution_mystery FOREIGN KEY (mysteryID) REFERENCES gTemp(mysteryID)
        ON UPDATE CASCADE ON DELETE CASCADE
);

-- Per-mystery CSS attribute overrides (applied when a mystery loads)
CREATE TABLE IF NOT EXISTS aTemp (
    attributeID INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mysteryID   INT         NOT NULL,
    css         VARCHAR(25) NOT NULL DEFAULT '',
    value       VARCHAR(10) NOT NULL DEFAULT '',
    CONSTRAINT fk_attr_mystery FOREIGN KEY (mysteryID) REFERENCES gTemp(mysteryID)
        ON UPDATE CASCADE ON DELETE CASCADE
);
