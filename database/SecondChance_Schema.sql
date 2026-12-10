-- SecondChance baseline for a fresh MySQL / MariaDB database.
-- In phpMyAdmin, create or select an empty database named sch
-- and import this file. This file creates tables in the selected database.
-- Seed data contains only categories and public application navigation.

SET NAMES utf8mb4;

CREATE TABLE categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fname VARCHAR(50) NOT NULL,
    lname VARCHAR(50) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20) DEFAULT NULL,
    role ENUM('user','admin') NOT NULL DEFAULT 'user',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    seller_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    item_condition ENUM('like_new','good','fair') NOT NULL,
    image VARCHAR(255) NOT NULL,
    instapay_account VARCHAR(20) DEFAULT NULL,
    admin_hidden TINYINT UNSIGNED NOT NULL DEFAULT 0,
    accepts_cash TINYINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('available','reserved','sold','hidden') NOT NULL DEFAULT 'available',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_products_seller_status (seller_id, status),
    KEY ix_products_category_status (category_id, status),
    CONSTRAINT fk_products_seller FOREIGN KEY (seller_id) REFERENCES users (id),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id),
    CONSTRAINT chk_products_price CHECK (price > 0),
    CONSTRAINT chk_products_accepts_cash CHECK (accepts_cash IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE conversations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    agreed_price DECIMAL(10,2) DEFAULT NULL,
    meetup_location VARCHAR(255) DEFAULT NULL,
    meetup_time VARCHAR(120) DEFAULT NULL,
    payment_method VARCHAR(60) DEFAULT NULL,
    agreement_notes TEXT,
    buyer_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    seller_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('open','completed') NOT NULL DEFAULT 'open',
    completed_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_conversations_pair (product_id, buyer_id, seller_id),
    KEY ix_conversations_buyer (buyer_id),
    KEY ix_conversations_seller (seller_id),
    CONSTRAINT fk_conversations_product FOREIGN KEY (product_id) REFERENCES products (id),
    CONSTRAINT fk_conversations_buyer FOREIGN KEY (buyer_id) REFERENCES users (id),
    CONSTRAINT fk_conversations_seller FOREIGN KEY (seller_id) REFERENCES users (id),
    CONSTRAINT chk_conversations_distinct_users CHECK (buyer_id <> seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE messages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    message_type VARCHAR(30) NOT NULL DEFAULT 'text',
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_messages_conversation_order (conversation_id, id),
    KEY ix_messages_sender (sender_id),
    CONSTRAINT fk_messages_conversation FOREIGN KEY (conversation_id)
        REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE wishlist_items (
    user_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, product_id),
    KEY ix_wishlist_product (product_id),
    CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_wishlist_product FOREIGN KEY (product_id)
        REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE menu_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id INT UNSIGNED DEFAULT NULL,
    label VARCHAR(100) NOT NULL,
    path VARCHAR(255) DEFAULT NULL,
    visibility ENUM('public','authenticated','admin') NOT NULL DEFAULT 'public',
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY ix_menu_parent_order (parent_id, sort_order, id),
    CONSTRAINT fk_menu_parent FOREIGN KEY (parent_id) REFERENCES menu_items (id),
    CONSTRAINT chk_menu_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO categories (id, name) VALUES
    (1, 'Books and Notes'),
    (2, 'Electronics and Calculators'),
    (3, 'Lab Equipment'),
    (4, 'Art and Architecture Supplies'),
    (5, 'University Accessories');

INSERT INTO menu_items (id, parent_id, label, path, visibility, sort_order) VALUES
    (1, NULL, 'Home', 'index.php', 'public', 10),
    (2, NULL, 'Marketplace', NULL, 'public', 20),
    (3, NULL, 'My Account', NULL, 'authenticated', 30),
    (4, NULL, 'Admin Dashboard', 'adminlogin.php', 'admin', 40);

INSERT INTO menu_items (parent_id, label, path, visibility, sort_order) VALUES
    (2, 'Browse products', 'index.php#showcaseSection', 'public', 10),
    (2, 'List an item', 'product-form.php', 'authenticated', 20),
    (3, 'Profile', 'profile.php', 'authenticated', 10),
    (3, 'My listings', 'seller.php', 'authenticated', 20),
    (3, 'Messages', 'chat.php', 'authenticated', 30);

-- PHP should check that a conversation's seller owns its product, and that
-- only a conversation participant can open it or post a message.
-- Menu visibility controls display. PHP routes still enforce permissions.

CREATE TABLE listing_reports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    reporter_id INT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    status ENUM('open','resolved') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_report_product_user (product_id, reporter_id),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE admin_activity (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id INT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

UPDATE menu_items SET is_active = 0 WHERE id IN (3, 4);
INSERT INTO menu_items (parent_id, label, path, visibility, sort_order) VALUES
    (NULL, 'Categories', 'index.php#categoriesSection', 'public', 21),
    (NULL, 'Messages', 'chat.php', 'authenticated', 22),
    (NULL, 'AI Price Check', 'index.php#aiPriceSection', 'public', 23),
    (NULL, 'How It Works', 'index.php#howItWorksSection', 'public', 24);
