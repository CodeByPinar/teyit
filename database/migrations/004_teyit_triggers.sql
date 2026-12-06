-- delimiter //
-- Teyit iş kuralları. Uygulama hesabı (teyit_app) bu tetikleyicileri
-- silemez ya da değiştiremez; kurallar uygulama kodu atlatılsa da geçerlidir.

-- ------------------------------------------------------------ Kampanya
-- Durum yalnızca ileri gider: taslak → açık → kapalı. Kapalı kampanya değişmez.
CREATE TRIGGER trg_campaign_bu BEFORE UPDATE ON campaigns FOR EACH ROW
BEGIN
    IF OLD.status = 'closed' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kapalı kampanya değiştirilemez.';
    END IF;
    IF NEW.status <> OLD.status AND NOT (
        (OLD.status = 'draft' AND NEW.status = 'active') OR (OLD.status = 'active' AND NEW.status = 'closed')) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kampanya durumu yalnızca taslak → açık → kapalı sırasıyla ilerler.';
    END IF;
    IF OLD.status = 'active' AND (NEW.reviewer_mode <> OLD.reviewer_mode OR NEW.scope <> OLD.scope) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Açılmış kampanyanın kapsamı ve gözden geçiren yöntemi değiştirilemez.';
    END IF;
    IF NEW.status = 'active' AND OLD.status = 'draft' THEN
        SET NEW.opened_at = NOW();
    END IF;
    IF NEW.status = 'closed' AND OLD.status = 'active' THEN
        SET NEW.closed_at = NOW();
    END IF;
END
//

CREATE TRIGGER trg_campaign_bd BEFORE DELETE ON campaigns FOR EACH ROW
BEGIN
    IF OLD.status <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yalnızca taslak kampanya silinebilir.';
    END IF;
END
//

CREATE TRIGGER trg_campaign_apps_bi BEFORE INSERT ON campaign_apps FOR EACH ROW
BEGIN
    IF (SELECT status FROM campaigns WHERE id = NEW.campaign_id) <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Açılmış kampanyanın kapsamı değiştirilemez.';
    END IF;
END
//

CREATE TRIGGER trg_campaign_apps_bd BEFORE DELETE ON campaign_apps FOR EACH ROW
BEGIN
    IF (SELECT status FROM campaigns WHERE id = OLD.campaign_id) NOT IN ('draft') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Açılmış kampanyanın kapsamı değiştirilemez.';
    END IF;
END
//

-- ------------------------------------------------------------ Gözden geçirme kalemleri
CREATE TRIGGER trg_item_bi BEFORE INSERT ON review_items FOR EACH ROW
BEGIN
    IF (SELECT status FROM campaigns WHERE id = NEW.campaign_id) <> 'draft' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kalemler yalnızca kampanya açılırken oluşturulur.';
    END IF;
    IF NEW.decision <> 'pending' OR NEW.remediation <> 'none' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Yeni kalem karar beklemeli.';
    END IF;
    IF NEW.reviewer_user_id IS NOT NULL AND NEW.person_email IS NOT NULL
       AND (SELECT email FROM users WHERE id = NEW.reviewer_user_id) = NEW.person_email THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kişi kendi erişimini gözden geçiremez.';
    END IF;
END
//

CREATE TRIGGER trg_item_bu BEFORE UPDATE ON review_items FOR EACH ROW
BEGIN
    DECLARE st VARCHAR(10);
    DECLARE rev_email VARCHAR(190);
    DECLARE dec_email VARCHAR(190);
    SET st = (SELECT status FROM campaigns WHERE id = OLD.campaign_id);

    -- Kampanya anındaki kopya değişmez (FK'nin NULL'lamasına izin verilir).
    IF NOT (NEW.campaign_id <=> OLD.campaign_id) OR NOT (NEW.app_id <=> OLD.app_id)
       OR NOT (NEW.account_id <=> OLD.account_id OR NEW.account_id IS NULL)
       OR NOT (NEW.person_id <=> OLD.person_id OR NEW.person_id IS NULL)
       OR NOT (NEW.app_name <=> OLD.app_name) OR NOT (NEW.account_name <=> OLD.account_name)
       OR NOT (NEW.entitlement_name <=> OLD.entitlement_name) OR NOT (NEW.person_name <=> OLD.person_name)
       OR NOT (NEW.person_email <=> OLD.person_email) OR NOT (NEW.person_status <=> OLD.person_status)
       OR NOT (NEW.department <=> OLD.department) OR NOT (NEW.last_login_at <=> OLD.last_login_at)
       OR NOT (NEW.flags <=> OLD.flags) OR NOT (NEW.flag_note <=> OLD.flag_note) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kampanya anındaki erişim bilgisi değiştirilemez.';
    END IF;

    -- Karar ve gözden geçiren yalnızca kampanya açıkken değişir.
    IF NOT (NEW.decision <=> OLD.decision) OR NOT (NEW.comment <=> OLD.comment)
       OR NOT (NEW.reviewer_user_id <=> OLD.reviewer_user_id) OR NOT (NEW.decided_by <=> OLD.decided_by) THEN
        IF st <> 'active' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kampanya açık değil; kararlar değiştirilemez.';
        END IF;
        IF OLD.remediation IN ('done_manual','verified') AND NOT (NEW.decision <=> OLD.decision) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Erişimi kaldırılmış kalemin kararı değiştirilemez.';
        END IF;
    END IF;

    IF NEW.reviewer_user_id IS NOT NULL AND NEW.person_email IS NOT NULL
       AND NOT (NEW.reviewer_user_id <=> OLD.reviewer_user_id) THEN
        SET rev_email = (SELECT email FROM users WHERE id = NEW.reviewer_user_id);
        IF rev_email = NEW.person_email THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kişi kendi erişimini gözden geçiremez.';
        END IF;
    END IF;

    IF NEW.decision = 'pending' THEN
        SET NEW.decided_by = NULL, NEW.decided_at = NULL;
    ELSEIF NOT (NEW.decision <=> OLD.decision) OR NOT (NEW.comment <=> OLD.comment) THEN
        IF NEW.decided_by IS NULL OR NOT (NEW.decided_by <=> NEW.reviewer_user_id) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kararı yalnızca kaleme atanmış gözden geçiren verebilir.';
        END IF;
        SET dec_email = (SELECT email FROM users WHERE id = NEW.decided_by);
        IF NEW.person_email IS NOT NULL AND dec_email = NEW.person_email THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kişi kendi erişimini gözden geçiremez.';
        END IF;
        IF NEW.decision = 'keep' AND NEW.flags <> '' AND (NEW.flags <> 'new')
           AND CHAR_LENGTH(TRIM(COALESCE(NEW.comment, ''))) < 5 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Riskli işaretli bir erişimi korumak için gerekçe yazın.';
        END IF;
        SET NEW.decided_at = NOW();
    END IF;

    -- Kaldırma takibi karara bağlıdır.
    IF NEW.decision = 'revoke' AND OLD.decision <> 'revoke' AND NEW.remediation = 'none' THEN
        SET NEW.remediation = 'open';
    END IF;
    IF NEW.decision <> 'revoke' AND NEW.remediation = 'open' THEN
        SET NEW.remediation = 'none';
    END IF;
    IF NEW.remediation IN ('open','done_manual','verified') AND NEW.decision <> 'revoke' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kaldırma takibi yalnızca "kaldırılsın" kararı için yapılır.';
    END IF;
    IF OLD.remediation = 'verified' AND NEW.remediation <> 'verified' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Doğrulanmış kaldırma geri alınamaz.';
    END IF;
    IF NEW.remediation = 'done_manual' AND OLD.remediation <> 'done_manual' THEN
        IF CHAR_LENGTH(TRIM(COALESCE(NEW.remediation_note, ''))) < 5 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Elle kaldırma için ne yapıldığını yazın (ör. iş kaydı numarası).';
        END IF;
        IF NEW.remediated_by IS NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kaldırmayı kimin yaptığı kaydedilmeli.';
        END IF;
        SET NEW.remediated_at = NOW();
    END IF;
    IF NEW.remediation = 'verified' AND OLD.remediation <> 'verified' THEN
        SET NEW.remediated_at = COALESCE(NEW.remediated_at, NOW());
    END IF;
END
//

CREATE TRIGGER trg_item_bd BEFORE DELETE ON review_items FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gözden geçirme kayıtları silinemez.';
END
//

-- ------------------------------------------------------------ İçe aktarma geçmişi
CREATE TRIGGER trg_import_bd BEFORE DELETE ON imports FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'İçe aktarma geçmişi silinemez.';
END
//
