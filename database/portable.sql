CREATE TABLE IF NOT EXISTS users (
    user_id       INTEGER PRIMARY KEY,
    username      TEXT COLLATE NOCASE  UNIQUE NOT NULL,
    email         TEXT COLLATE NOCASE UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    auth_token    VARCHAR(64)  NULL,
    created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    last_login    TIMESTAMP    NULL,
    is_active     TINYINT(1)   DEFAULT 1);

CREATE TABLE IF NOT EXISTS products (
    product_id        INTEGER PRIMARY KEY,
    original_url      TEXT         NOT NULL,
    url_hash          VARCHAR(64)  UNIQUE NOT NULL,
    product_name      VARCHAR(255) NOT NULL,
    product_image_url TEXT         NULL,
    category          VARCHAR(100) NULL,
    first_scraped_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    last_scraped_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    scrape_count      INT          DEFAULT 1,
    is_active         TINYINT(1)   DEFAULT 1);

CREATE TABLE IF NOT EXISTS prices (
    price_id       INTEGER PRIMARY KEY,
    product_id     INT           NOT NULL,
    platform       VARCHAR(50)   NOT NULL,
    price          DECIMAL(10,2) NOT NULL,
    currency       VARCHAR(3)    DEFAULT 'INR',
    availability   VARCHAR(50)   NULL,
    product_link   TEXT          NULL,
    scraped_at     TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE);

CREATE TABLE IF NOT EXISTS cart (
    cart_id    INTEGER PRIMARY KEY,
    user_id    INT NOT NULL,
    product_id INT NOT NULL,
    quantity   INT DEFAULT 1,
    added_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(user_id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE (user_id, product_id));

CREATE TABLE IF NOT EXISTS wishlist (
    wishlist_id    INTEGER PRIMARY KEY,
    user_id        INT           NOT NULL,
    product_id     INT           NOT NULL,
    target_price   DECIMAL(10,2) NULL,
    alert_enabled  TINYINT(1)    DEFAULT 1,
    added_at       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(user_id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE (user_id, product_id));

CREATE TABLE IF NOT EXISTS notifications (
    notification_id INTEGER PRIMARY KEY,
    user_id         INT           NOT NULL,
    product_id      INT           NOT NULL,
    message         TEXT          NOT NULL,
    old_price       DECIMAL(10,2) NULL,
    new_price       DECIMAL(10,2) NULL,
    is_read         TINYINT(1)    DEFAULT 0,
    created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(user_id)    ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE);

CREATE TABLE IF NOT EXISTS price_cache (
    cache_id     INTEGER PRIMARY KEY,
    url_hash     VARCHAR(64) UNIQUE NOT NULL,
    scraped_data JSON        NOT NULL,
    cached_at    TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    expires_at   TIMESTAMP   NULL DEFAULT NULL,
    hit_count    INT         DEFAULT 0);

CREATE TABLE IF NOT EXISTS scrape_requests (
    request_id       INTEGER PRIMARY KEY,
    user_id          INT     NULL,
    product_url      TEXT    NOT NULL,
    request_ip       VARCHAR(45) NULL,
    success          TINYINT(1)  DEFAULT 1,
    error_message    TEXT    NULL,
    response_time_ms INT     NULL,
    requested_at     TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL);

CREATE TABLE IF NOT EXISTS search_history (
    history_id INTEGER PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    searched_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE (user_id, product_id)
);

CREATE TABLE IF NOT EXISTS flash_deals (
    deal_id        INTEGER PRIMARY KEY,
    title          VARCHAR(255)  NOT NULL,
    emoji          VARCHAR(10)   NOT NULL,
    platform       VARCHAR(50)   NOT NULL,
    price          DECIMAL(10,2) NOT NULL,
    original_price DECIMAL(10,2) NOT NULL,
    discount_pct   INT           NOT NULL,
    deal_url       TEXT          NULL,
    badge          VARCHAR(20)   DEFAULT 'NONE',
    is_active      TINYINT(1)    DEFAULT 1,
    created_at     TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO flash_deals (title, emoji, platform, price, original_price, discount_pct, badge) VALUES
('Philips Air Fryer HD9200 Digital',   '🍲', 'Amazon',   6999,  9999,  30, 'WAIT'),
('Milton Thermosteel Flask 1L',        '🧴', 'Flipkart', 899,   1299,  31, 'MONITOR'),
('Prestige Pressure Cooker 5L',        '🥘', 'Amazon',   2499,  3999,  27, 'BUY_NOW'),
('Hawkins Futura Stick Fry Pan 26cm',  '🍳', 'Myntra',   1599,  2799,  27, 'BUY_NOW'),
('Wonderchef Granite Cookware Set 5pc','🫕', 'Flipkart', 5999,  8999,  33, 'WAIT'),
('boAt Airdopes 141 TWS Earbuds',      '🎧', 'Amazon',   1299,  2990,  57, 'BUY_NOW'),
('Samsung 25L Convection Microwave',   '📡', 'Flipkart', 10999, 18000, 39, 'MONITOR'),
('Skullcandy Crusher ANC 2 Headphones','🎵', 'Amazon',   8499,  13999, 39, 'MONITOR');
CREATE INDEX IF NOT EXISTS prices_by_product ON prices(product_id, scraped_at);
CREATE INDEX IF NOT EXISTS active_sessions ON users(auth_token);
