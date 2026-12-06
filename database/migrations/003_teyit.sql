-- Teyit — erişim gözden geçirme şeması.
--
-- Kavramlar:
--   people        : kurumdaki kişiler (personel listesi ya da dizin). Kimin kim
--                   olduğunu, birimini, yöneticisini ve çalışıp çalışmadığını söyler.
--   apps          : erişimi gözden geçirilen sistemler (AD, ERP, VPN, GLPI…).
--   entitlements  : bir sistemdeki rol ya da grup ("Muhasebe-Okuma", "Domain Admins").
--   accounts      : bir sistemdeki hesabın bir yetkisi. Bir hesap üç role sahipse üç satır.
--                   removed_at NULL ise erişim hâlâ var.
--   campaigns     : belirli sistemlerin erişimlerinin belirli bir tarihe kadar
--                   gözden geçirildiği tur (ör. "2026 4. çeyrek").
--   review_items  : kampanya açılırken erişimlerin dondurulmuş kopyası ve
--                   gözden geçirenin kararı.
--
-- Kurallar 004_teyit_triggers.sql dosyasında, veritabanında uygulanır.

SET NAMES utf8mb4;

CREATE TABLE people (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username       VARCHAR(120) NULL,
    email          VARCHAR(190) NULL,
    employee_no    VARCHAR(40)  NULL,
    name           VARCHAR(160) NOT NULL,
    title          VARCHAR(160) NULL,
    department     VARCHAR(120) NULL,
    manager_id     INT UNSIGNED NULL,
    status         ENUM('active','leaver','disabled') NOT NULL DEFAULT 'active',
    left_on        DATE NULL,
    source         ENUM('csv','ldap','manual') NOT NULL DEFAULT 'csv',
    external_id    VARCHAR(500) NULL,
    last_seen_at   DATETIME NULL,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_people_username (username),
    UNIQUE KEY uq_people_email (email),
    KEY idx_people_manager (manager_id),
    KEY idx_people_status (status),
    CONSTRAINT fk_people_manager FOREIGN KEY (manager_id) REFERENCES people (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE apps (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120) NOT NULL UNIQUE,
    description     VARCHAR(500) NULL,
    owner_user_id   INT UNSIGNED NULL,
    criticality     ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
    source          ENUM('csv','ldap','glpi') NOT NULL DEFAULT 'csv',
    dormant_days    SMALLINT UNSIGNED NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    last_import_at  DATETIME NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_app_owner FOREIGN KEY (owner_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_app_dormant CHECK (dormant_days IS NULL OR dormant_days BETWEEN 7 AND 730)
) ENGINE=InnoDB;

CREATE TABLE entitlements (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_id         INT UNSIGNED NOT NULL,
    name           VARCHAR(255) NOT NULL,
    description    VARCHAR(500) NULL,
    is_privileged  TINYINT(1) NOT NULL DEFAULT 0,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ent (app_id, name),
    CONSTRAINT fk_ent_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE imports (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20) NOT NULL UNIQUE,
    kind            ENUM('people','access') NOT NULL,
    app_id          INT UNSIGNED NULL,
    source          ENUM('csv','ldap','glpi') NOT NULL,
    file_name       VARCHAR(255) NULL,
    file_sha256     CHAR(64) NULL,
    full_snapshot   TINYINT(1) NOT NULL DEFAULT 1,
    row_count       INT UNSIGNED NOT NULL DEFAULT 0,
    added           INT UNSIGNED NOT NULL DEFAULT 0,
    removed         INT UNSIGNED NOT NULL DEFAULT 0,
    changed         INT UNSIGNED NOT NULL DEFAULT 0,
    unmatched       INT UNSIGNED NOT NULL DEFAULT 0,
    verified        INT UNSIGNED NOT NULL DEFAULT 0,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_import_app (app_id, created_at),
    CONSTRAINT fk_import_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE,
    CONSTRAINT fk_import_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_import_kind CHECK ((kind = 'people' AND app_id IS NULL) OR (kind = 'access' AND app_id IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE accounts (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    app_id           INT UNSIGNED NOT NULL,
    entitlement_id   INT UNSIGNED NOT NULL,
    account_name     VARCHAR(190) NOT NULL,
    person_id        INT UNSIGNED NULL,
    person_ref       VARCHAR(190) NULL,
    account_status   ENUM('active','disabled') NOT NULL DEFAULT 'active',
    last_login_at    DATETIME NULL,
    first_seen_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    removed_at       DATETIME NULL,
    last_import_id   INT UNSIGNED NULL,
    UNIQUE KEY uq_account (app_id, account_name, entitlement_id),
    KEY idx_account_person (person_id),
    KEY idx_account_current (app_id, removed_at),
    CONSTRAINT fk_acc_app FOREIGN KEY (app_id) REFERENCES apps (id) ON DELETE CASCADE,
    CONSTRAINT fk_acc_ent FOREIGN KEY (entitlement_id) REFERENCES entitlements (id) ON DELETE CASCADE,
    CONSTRAINT fk_acc_person FOREIGN KEY (person_id) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_acc_import FOREIGN KEY (last_import_id) REFERENCES imports (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Görev ayrılığı: aynı kişide birlikte bulunmaması gereken iki yetki.
CREATE TABLE sod_rules (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(160) NOT NULL,
    ent_a_id     INT UNSIGNED NOT NULL,
    ent_b_id     INT UNSIGNED NOT NULL,
    description  VARCHAR(500) NULL,
    is_active    TINYINT(1) NOT NULL DEFAULT 1,
    created_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sod (ent_a_id, ent_b_id),
    CONSTRAINT fk_sod_a FOREIGN KEY (ent_a_id) REFERENCES entitlements (id) ON DELETE CASCADE,
    CONSTRAINT fk_sod_b FOREIGN KEY (ent_b_id) REFERENCES entitlements (id) ON DELETE CASCADE,
    CONSTRAINT chk_sod_pair CHECK (ent_a_id < ent_b_id)
) ENGINE=InnoDB;

CREATE TABLE campaigns (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(20) NOT NULL UNIQUE,
    name            VARCHAR(160) NOT NULL,
    reviewer_mode   ENUM('manager','owner') NOT NULL DEFAULT 'manager',
    scope           ENUM('all','privileged') NOT NULL DEFAULT 'all',
    status          ENUM('draft','active','closed') NOT NULL DEFAULT 'draft',
    due_on          DATE NOT NULL,
    note            VARCHAR(1000) NULL,
    created_by      INT UNSIGNED NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    opened_at       DATETIME NULL,
    opened_by       INT UNSIGNED NULL,
    closed_at       DATETIME NULL,
    closed_by       INT UNSIGNED NULL,
    KEY idx_campaign_status (status),
    CONSTRAINT fk_camp_created FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_camp_opened FOREIGN KEY (opened_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_camp_closed FOREIGN KEY (closed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE campaign_apps (
    campaign_id  INT UNSIGNED NOT NULL,
    app_id       INT UNSIGNED NOT NULL,
    PRIMARY KEY (campaign_id, app_id),
    CONSTRAINT fk_ca_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns (id) ON DELETE CASCADE,
    CONSTRAINT fk_ca_app FOREIGN KEY (app_id) REFERENCES apps (id)
) ENGINE=InnoDB;

CREATE TABLE review_items (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id       INT UNSIGNED NOT NULL,
    account_id        BIGINT UNSIGNED NULL,
    app_id            INT UNSIGNED NOT NULL,
    person_id         INT UNSIGNED NULL,
    -- Kampanya açıldığı andaki durum (sonradan değişmez):
    app_name          VARCHAR(120) NOT NULL,
    account_name      VARCHAR(190) NOT NULL,
    entitlement_name  VARCHAR(255) NOT NULL,
    person_name       VARCHAR(160) NULL,
    person_email      VARCHAR(190) NULL,
    person_status     ENUM('active','leaver','disabled') NULL,
    department        VARCHAR(120) NULL,
    last_login_at     DATETIME NULL,
    flags             SET('orphan','leaver','dormant','privileged','sod','new','disabled_account') NOT NULL DEFAULT '',
    flag_note         VARCHAR(500) NULL,
    -- Gözden geçirme:
    reviewer_user_id  INT UNSIGNED NULL,
    reviewer_reason   ENUM('manager','owner','escalated','assigned') NULL,
    decision          ENUM('pending','keep','revoke') NOT NULL DEFAULT 'pending',
    comment           VARCHAR(1000) NULL,
    decided_by        INT UNSIGNED NULL,
    decided_at        DATETIME NULL,
    -- Kaldırma takibi (yalnızca revoke):
    remediation       ENUM('none','open','done_manual','verified') NOT NULL DEFAULT 'none',
    remediated_at     DATETIME NULL,
    remediated_by     INT UNSIGNED NULL,
    remediation_note  VARCHAR(1000) NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_item (campaign_id, account_id),
    KEY idx_item_reviewer (reviewer_user_id, decision),
    KEY idx_item_remediation (remediation),
    KEY idx_item_account (account_id),
    CONSTRAINT fk_item_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns (id),
    CONSTRAINT fk_item_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE SET NULL,
    CONSTRAINT fk_item_app FOREIGN KEY (app_id) REFERENCES apps (id),
    CONSTRAINT fk_item_person FOREIGN KEY (person_id) REFERENCES people (id) ON DELETE SET NULL,
    CONSTRAINT fk_item_reviewer FOREIGN KEY (reviewer_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_item_decider FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_item_remediator FOREIGN KEY (remediated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Parola belirleme bağlantıları (gözden geçirenlere e-postayla gider).
-- Belirtecin kendisi saklanmaz, yalnızca SHA-256 özeti.
CREATE TABLE invites (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    token_hash  CHAR(64) NOT NULL UNIQUE,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    created_by  INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_invite_user (user_id),
    CONSTRAINT fk_invite_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE mail_log (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind         VARCHAR(32) NOT NULL,
    recipient    VARCHAR(190) NOT NULL,
    user_id      INT UNSIGNED NULL,
    campaign_id  INT UNSIGNED NULL,
    subject      VARCHAR(255) NOT NULL,
    status       ENUM('sent','failed','skipped') NOT NULL,
    error        VARCHAR(500) NULL,
    sent_on      DATE NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_mail_dedupe (kind, user_id, campaign_id, sent_on),
    KEY idx_mail_time (created_at)
) ENGINE=InnoDB;

-- Dizin ve GLPI eşitleme geçmişi.
CREATE TABLE sync_runs (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source       ENUM('ldap','glpi') NOT NULL,
    status       ENUM('ok','failed') NOT NULL,
    summary      VARCHAR(1000) NULL,
    started_by   INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sync_time (source, created_at)
) ENGINE=InnoDB;
