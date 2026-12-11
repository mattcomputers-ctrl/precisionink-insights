-- ============================================================
-- 021 — Inventory Variation (Matt, 2026-12-11): per-item inventory
-- as of a date, cached locally so before/after comparisons around a
-- physical inventory are instant. The CMS GetInventoryAtDate TVF
-- (~45 s/call) is queried ONCE per date, summed per item, with the
-- pack → master item mapping resolved at fetch time (a pack's master
-- is the bulk its recipe packages; anything else is its own master).
-- ============================================================

CREATE TABLE IF NOT EXISTS inv_var_snapshots (
    snapshot_date DATE NOT NULL,
    item_code     VARCHAR(40) NOT NULL,
    master_code   VARCHAR(40) NOT NULL,          -- roll-up key
    description   VARCHAR(255) NOT NULL DEFAULT '',
    gl_group      VARCHAR(64)  NOT NULL DEFAULT '',
    unit          VARCHAR(16)  NOT NULL DEFAULT '',
    qty           DOUBLE NOT NULL DEFAULT 0,
    value         DECIMAL(18,2) NOT NULL DEFAULT 0,   -- actual-cost basis
    captured_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (snapshot_date, item_code),
    KEY idx_master (snapshot_date, master_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_migrations (version) VALUES ('021_inventory_variation')
ON DUPLICATE KEY UPDATE version = version;
