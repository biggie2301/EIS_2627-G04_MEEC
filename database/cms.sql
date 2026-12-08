-- =============================================================================
--  Courier Management System (CMS) — physical database script
--  EIS 2026/27 · Group G04 · MEEC · Sprint 2
--
--  How to use: open phpMyAdmin (http://localhost/phpmyadmin), click "Import"
--  on the main page (no database selected), choose this file and click
--  "Import". The script deletes and recreates the whole `cms_g04` database,
--  so run it again whenever someone pushes a new version of this file.
--
--  Engine: MariaDB / MySQL (InnoDB, utf8mb4). All demo accounts use the
--  password  demo123  (stored as a bcrypt hash made with password_hash()).
--
--  Sample dates are relative to the moment you import (NOW(), CURDATE()),
--  so the data always looks recent: today's routes, expiring documents and
--  the revenue of the last months are correct on any day you import it.
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP DATABASE IF EXISTS cms_g04;
CREATE DATABASE cms_g04 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cms_g04;

SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- USERS — one table for the four roles. account_status + validated_by record
-- the validation workflow (staff validates couriers, admin validates staff;
-- clients are approved when they register).
-- -----------------------------------------------------------------------------
CREATE TABLE users (
    user_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username        VARCHAR(40)  NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    email           VARCHAR(120) NOT NULL,
    name            VARCHAR(120) NOT NULL,
    phone           VARCHAR(20)  NULL,
    nif             CHAR(9)      NULL,
    role            ENUM('client','courier','staff','admin') NOT NULL,
    account_status  ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    validated_by    INT UNSIGNED NULL,
    validated_at    DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uk_users_username (username),
    UNIQUE KEY uk_users_email (email),
    UNIQUE KEY uk_users_nif (nif),
    KEY idx_users_role_status (role, account_status),
    CONSTRAINT fk_users_validated_by FOREIGN KEY (validated_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_users_nif CHECK (nif IS NULL OR nif REGEXP '^[0-9]{9}$')
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- VEHICLE_TYPES — Bike, Moto, Van, Truck. Their capacity limits are the ones
-- used to validate a route (Sprint 2 brief, WP2: "vehicle's capacity limit
-- (from Vehicle_Type)").
-- -----------------------------------------------------------------------------
CREATE TABLE vehicle_types (
    type_id         TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    type_name       VARCHAR(20)  NOT NULL,
    description     VARCHAR(255) NULL,
    max_weight_kg   DECIMAL(8,2) NOT NULL,
    max_volume_m3   DECIMAL(6,3) NOT NULL,
    PRIMARY KEY (type_id),
    UNIQUE KEY uk_vehicle_types_name (type_name),
    CONSTRAINT chk_vehicle_types_capacity CHECK (max_weight_kg > 0 AND max_volume_m3 > 0)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- PRICING_CONFIG — order price parameters set by the administrator.
-- Every change inserts a new row (history); the row with the highest
-- pricing_id is the current price. Each order points to the row it was
-- priced with, so its price breakdown can always be shown.
--   Price = fee_base + distance_km × rate_km
--           + MAX(actual kg, volume m3 × volumetric_factor) × rate_kg
-- -----------------------------------------------------------------------------
CREATE TABLE pricing_config (
    pricing_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    fee_base          DECIMAL(6,2) NOT NULL,
    rate_km           DECIMAL(6,2) NOT NULL,
    rate_kg           DECIMAL(6,2) NOT NULL,
    volumetric_factor SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    set_by            INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (pricing_id),
    CONSTRAINT fk_pricing_set_by FOREIGN KEY (set_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_pricing_values CHECK (fee_base >= 0 AND rate_km >= 0 AND rate_kg >= 0 AND volumetric_factor > 0)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- VEHICLES — registered by a courier, approved by staff. Document files are
-- stored in storage/vehicle_docs/ (paths relative to storage/).
-- -----------------------------------------------------------------------------
CREATE TABLE vehicles (
    vehicle_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    courier_id             INT UNSIGNED NOT NULL,
    type_id                TINYINT UNSIGNED NOT NULL,
    license_plate          VARCHAR(10)  NOT NULL,
    model                  VARCHAR(80)  NOT NULL,
    insurance_expiry_date  DATE         NOT NULL,
    inspection_expiry_date DATE         NOT NULL,
    insurance_doc          VARCHAR(255) NULL,
    inspection_doc         VARCHAR(255) NULL,
    approval_status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    approved_by            INT UNSIGNED NULL,
    approved_at            DATETIME     NULL,
    docs_updated_at        DATETIME     NULL,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (vehicle_id),
    UNIQUE KEY uk_vehicles_plate (license_plate),
    KEY idx_vehicles_courier (courier_id),
    KEY idx_vehicles_status (approval_status),
    CONSTRAINT fk_vehicles_courier FOREIGN KEY (courier_id)
        REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_vehicles_type FOREIGN KEY (type_id)
        REFERENCES vehicle_types (type_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_vehicles_approved_by FOREIGN KEY (approved_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- PRODUCTS — cargo items registered by a client.
-- -----------------------------------------------------------------------------
CREATE TABLE products (
    product_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id    INT UNSIGNED NOT NULL,
    description  VARCHAR(255) NOT NULL,
    category     VARCHAR(40)  NOT NULL,
    weight_kg    DECIMAL(8,2) NOT NULL,
    volume_m3    DECIMAL(8,4) NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (product_id),
    KEY idx_products_client (client_id),
    CONSTRAINT fk_products_client FOREIGN KEY (client_id)
        REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_products_size CHECK (weight_kg > 0 AND volume_m3 > 0)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- ROUTES — one courier + one vehicle + one or more orders (route pooling,
-- WP2). Business rule: a courier has at most one route that is 'initiated'
-- or 'in_progress' (checked in the business logic layer).
-- -----------------------------------------------------------------------------
CREATE TABLE routes (
    route_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    courier_id    INT UNSIGNED NOT NULL,
    vehicle_id    INT UNSIGNED NOT NULL,
    status        ENUM('initiated','in_progress','completed','cancelled') NOT NULL DEFAULT 'initiated',
    distance_km   DECIMAL(7,2) NULL,
    started_at    DATETIME     NULL,
    completed_at  DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (route_id),
    KEY idx_routes_courier_status (courier_id, status),
    CONSTRAINT fk_routes_courier FOREIGN KEY (courier_id)
        REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_routes_vehicle FOREIGN KEY (vehicle_id)
        REFERENCES vehicles (vehicle_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_routes_distance CHECK (distance_km IS NULL OR distance_km >= 0)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- ORDERS — delivery requests. Status flow:
--   awaiting_payment → pending → initiated → in_progress → completed
--   (WP4) initiated / in_progress → rto_hold → in_progress | returned
--   cancelled: the client cancelled before a courier accepted.
-- A courier cancelling a job sends the order back to 'pending' with
-- route_id = NULL and attempt + 1.
-- total_weight_kg / total_volume_m3 are the declared totals when the order
-- was placed (snapshot); actual_weight_kg is measured at pickup (WP4).
-- delivery_code is the WP5 code given to the recipient.
-- -----------------------------------------------------------------------------
CREATE TABLE orders (
    order_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id          INT UNSIGNED NOT NULL,
    route_id           INT UNSIGNED NULL,
    pricing_id         INT UNSIGNED NOT NULL,
    origin_lat         DECIMAL(9,6) NOT NULL,
    origin_long        DECIMAL(9,6) NOT NULL,
    dest_lat           DECIMAL(9,6) NOT NULL,
    dest_long          DECIMAL(9,6) NOT NULL,
    distance_km        DECIMAL(7,2) NOT NULL,
    total_weight_kg    DECIMAL(8,2) NOT NULL,
    total_volume_m3    DECIMAL(8,4) NOT NULL,
    actual_weight_kg   DECIMAL(8,2) NULL,
    price_eur          DECIMAL(8,2) NOT NULL,
    rto_fee_eur        DECIMAL(8,2) NULL,
    status             ENUM('awaiting_payment','pending','initiated','in_progress',
                            'rto_hold','completed','returned','cancelled')
                       NOT NULL DEFAULT 'awaiting_payment',
    attempt            TINYINT UNSIGNED NOT NULL DEFAULT 1,
    delivery_code      CHAR(6)  NULL,
    code_generated_at  DATETIME NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at       DATETIME NULL,
    PRIMARY KEY (order_id),
    KEY idx_orders_client (client_id),
    KEY idx_orders_route (route_id),
    KEY idx_orders_status (status),
    CONSTRAINT fk_orders_client FOREIGN KEY (client_id)
        REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_orders_route FOREIGN KEY (route_id)
        REFERENCES routes (route_id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_orders_pricing FOREIGN KEY (pricing_id)
        REFERENCES pricing_config (pricing_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_orders_coords CHECK (origin_lat BETWEEN -90 AND 90 AND dest_lat BETWEEN -90 AND 90
                                        AND origin_long BETWEEN -180 AND 180 AND dest_long BETWEEN -180 AND 180),
    CONSTRAINT chk_orders_values CHECK (distance_km >= 0 AND total_weight_kg > 0 AND total_volume_m3 > 0
                                        AND price_eur >= 0 AND attempt >= 1
                                        AND (actual_weight_kg IS NULL OR actual_weight_kg > 0)
                                        AND (rto_fee_eur IS NULL OR rto_fee_eur >= 0))
) ENGINE=InnoDB AUTO_INCREMENT=1001;

-- -----------------------------------------------------------------------------
-- ORDER_PRODUCTS — associative table: an order has 1..N products and a
-- product can be in many orders (M:N).
-- -----------------------------------------------------------------------------
CREATE TABLE order_products (
    order_id    INT UNSIGNED NOT NULL,
    product_id  INT UNSIGNED NOT NULL,
    quantity    TINYINT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (order_id, product_id),
    KEY idx_order_products_product (product_id),
    CONSTRAINT fk_order_products_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_products_product FOREIGN KEY (product_id)
        REFERENCES products (product_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_order_products_qty CHECK (quantity BETWEEN 1 AND 99)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- PROOFS_OF_DELIVERY — mandatory e-POD of a completed order (1 : 0..1).
-- file_path is relative to storage/ (signature PNG or delivery photo).
-- code_verified records the WP5 recipient code check.
-- -----------------------------------------------------------------------------
CREATE TABLE proofs_of_delivery (
    pod_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id        INT UNSIGNED NOT NULL,
    pod_type        ENUM('signature','photo') NOT NULL,
    file_path       VARCHAR(255) NOT NULL,
    recipient_name  VARCHAR(120) NOT NULL,
    code_verified   TINYINT(1)   NOT NULL DEFAULT 0,
    submitted_by    INT UNSIGNED NULL,
    submitted_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (pod_id),
    UNIQUE KEY uk_pod_order (order_id),
    CONSTRAINT fk_pod_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pod_submitted_by FOREIGN KEY (submitted_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- ORDER_STATUS_HISTORY — audit trail of every status change. Feeds the order
-- timeline and the dashboard statistics (delivery speed, RTO rate).
-- -----------------------------------------------------------------------------
CREATE TABLE order_status_history (
    history_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id    INT UNSIGNED NOT NULL,
    changed_by  INT UNSIGNED NULL,
    old_status  ENUM('awaiting_payment','pending','initiated','in_progress',
                     'rto_hold','completed','returned','cancelled') NULL,
    new_status  ENUM('awaiting_payment','pending','initiated','in_progress',
                     'rto_hold','completed','returned','cancelled') NOT NULL,
    note        VARCHAR(255) NULL,
    changed_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_history_order (order_id, changed_at),
    CONSTRAINT fk_history_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_history_changed_by FOREIGN KEY (changed_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- VEHICLE_ALERTS — alerts for staff (documents updated, expired or expiring).
-- -----------------------------------------------------------------------------
CREATE TABLE vehicle_alerts (
    alert_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    vehicle_id   INT UNSIGNED NOT NULL,
    alert_type   ENUM('doc_updated','insurance_expired','inspection_expired','expiring_soon') NOT NULL,
    message      VARCHAR(255) NOT NULL,
    resolved_by  INT UNSIGNED NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at  DATETIME NULL,
    PRIMARY KEY (alert_id),
    KEY idx_alerts_vehicle (vehicle_id),
    CONSTRAINT fk_alerts_vehicle FOREIGN KEY (vehicle_id)
        REFERENCES vehicles (vehicle_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_alerts_resolved_by FOREIGN KEY (resolved_by)
        REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- PAYMENTS — MockGateway payments (WP1). 'order' pays the order price;
-- 'rto_fee' pays the extra fee of a Return-to-Origin hold (WP4).
-- gateway_payment_id is the payment_id returned by MockGateway's init call.
-- -----------------------------------------------------------------------------
CREATE TABLE payments (
    payment_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id            INT UNSIGNED NOT NULL,
    payment_type        ENUM('order','rto_fee') NOT NULL DEFAULT 'order',
    amount_eur          DECIMAL(8,2) NOT NULL,
    currency            CHAR(3)      NOT NULL DEFAULT 'EUR',
    gateway_payment_id  VARCHAR(64)  NULL,
    payment_url         VARCHAR(255) NULL,
    status              ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at             DATETIME NULL,
    PRIMARY KEY (payment_id),
    UNIQUE KEY uk_payments_gateway_id (gateway_payment_id),
    KEY idx_payments_order (order_id, payment_type),
    KEY idx_payments_status_paid (status, paid_at),
    CONSTRAINT fk_payments_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_payments_amount CHECK (amount_eur > 0)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- DISPATCH_OFFERS — WP3 dispatch queue. When an order becomes 'pending' it
-- is offered to the nearest available courier, who has until expires_at
-- (60 s) to accept or decline. A declined or expired offer goes to the next
-- nearest courier.
-- -----------------------------------------------------------------------------
CREATE TABLE dispatch_offers (
    offer_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id      INT UNSIGNED NOT NULL,
    courier_id    INT UNSIGNED NOT NULL,
    distance_km   DECIMAL(7,2) NULL,
    status        ENUM('offered','accepted','declined','expired') NOT NULL DEFAULT 'offered',
    offered_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at    DATETIME NOT NULL,
    responded_at  DATETIME NULL,
    PRIMARY KEY (offer_id),
    KEY idx_offers_courier_status (courier_id, status),
    KEY idx_offers_order (order_id),
    CONSTRAINT fk_offers_order FOREIGN KEY (order_id)
        REFERENCES orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_offers_courier FOREIGN KEY (courier_id)
        REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_offers_window CHECK (expires_at > offered_at)
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- VIEW v_courier_last_dropoff — WP3: a courier's location is the destination
-- of the last order they delivered. Couriers with no delivery yet are not in
-- the view (the application uses FEUP as their location).
-- -----------------------------------------------------------------------------
CREATE VIEW v_courier_last_dropoff AS
SELECT r.courier_id,
       o.order_id,
       o.dest_lat  AS lat,
       o.dest_long AS lng,
       o.completed_at
FROM orders o
JOIN routes r ON r.route_id = o.route_id
WHERE o.status = 'completed'
  AND o.completed_at = (
        SELECT MAX(o2.completed_at)
        FROM orders o2
        JOIN routes r2 ON r2.route_id = o2.route_id
        WHERE o2.status = 'completed' AND r2.courier_id = r.courier_id
  );

-- =============================================================================
--  SAMPLE DATA
-- =============================================================================


-- Demo accounts (password for all: demo123)
--   admin@cms.pt · staff@cms.pt · courier@cms.pt · client@cms.pt

INSERT INTO users (user_id, username, password_hash, email, name, phone, nif, role, account_status, validated_by, validated_at, created_at) VALUES
    (1, 'admin', '$2y$10$kA2IWZAVEcKgaCi1FVS.8eQQso.HVOZR5lIsH5wwr9vjL5dJLaGSC', 'admin@cms.pt', 'Ana Ferreira', '912345601', '245678901', 'admin', 'approved', NULL, NOW() - INTERVAL 200 DAY, NOW() - INTERVAL 200 DAY),
    (2, 'rcosta', '$2y$10$UBeeb3Q.knNRDqMZEhv7veCHmTbIDHITFH0WpB1a0HP1mj1nCPiWm', 'staff@cms.pt', 'Rui Costa', '912345602', '256789012', 'staff', 'approved', 1, NOW() - INTERVAL 150 DAY, NOW() - INTERVAL 152 DAY),
    (3, 'jlima', '$2y$10$ePEqHmB/QGaw3p9tGPN5TeVHAX2jXcoUjGR5nL/kU.rMDEQoai2me', 'joana.staff@cms.pt', 'Joana Lima', '913456703', '267890123', 'staff', 'pending', NULL, NULL, NOW() - INTERVAL 2 DAY),
    (4, 'pnunes', '$2y$10$6VGd9vAO6cY1i/0hP92ZLecdKWqDpHMfxhIPlnA4IritXp805E2GW', 'pedro.staff@cms.pt', 'Pedro Nunes', '914567804', '278901234', 'staff', 'pending', NULL, NULL, NOW() - INTERVAL 1 DAY),
    (5, 'msantos', '$2y$10$Q2PEyDaS/TmruFtvetWPZeB9wfoKYQwvdQr7LI/Dww0uFjQTkqhqK', 'courier@cms.pt', 'Miguel Santos', '915678905', '289012345', 'courier', 'approved', 2, NOW() - INTERVAL 120 DAY, NOW() - INTERVAL 121 DAY),
    (6, 'salmeida', '$2y$10$stkTPCgDypyDIoDPAJmy7uOxOhA2NCOIMc2pg4HmPXNs8WzlnCHv2', 'sofia.courier@cms.pt', 'Sofia Almeida', '916789006', '290123456', 'courier', 'approved', 2, NOW() - INTERVAL 90 DAY, NOW() - INTERVAL 92 DAY),
    (7, 'tmendes', '$2y$10$.BtlSJzalkD3Dy.6QBPguO2NTd386KK6tCNiEsI9Nh2LmdXzppVWW', 'tiago.courier@cms.pt', 'Tiago Mendes', '917890107', '201234567', 'courier', 'pending', NULL, NULL, NOW() - INTERVAL 3 DAY),
    (8, 'icarvalho', '$2y$10$oHBHR1qlhUv9UpHZlu479.9DOOcC7OC12C56nv/reFTZseEGxwTOC', 'ines.courier@cms.pt', 'Inês Carvalho', '918901208', '212345678', 'courier', 'pending', NULL, NULL, NOW() - INTERVAL 1 DAY),
    (9, 'crodrigues', '$2y$10$NISPb90BNYYkBis8Ibc9eOqpZ9dt.2NIdozczB3m0vXpA756aEXCC', 'client@cms.pt', 'Carla Rodrigues', '919012309', '223456789', 'client', 'approved', NULL, NOW() - INTERVAL 80 DAY, NOW() - INTERVAL 80 DAY),
    (10, 'jpereira', '$2y$10$hxr2iFMwpHV7WblANbzYKe8o3RpR5AkJAlO/Etwoc.uvR7KEDowWC', 'joao.client@cms.pt', 'João Pereira', '921234510', '234567890', 'client', 'approved', NULL, NOW() - INTERVAL 60 DAY, NOW() - INTERVAL 60 DAY),
    (11, 'msilva', '$2y$10$4kdv1E9nO8UE/RQPc7/SNeXVbP5kIwrxVgEI4TdDbrI1sJLmwKM22', 'marta.client@cms.pt', 'Marta Silva', '922345611', '245678912', 'client', 'approved', NULL, NOW() - INTERVAL 30 DAY, NOW() - INTERVAL 30 DAY);

INSERT INTO vehicle_types (type_id, type_name, description, max_weight_kg, max_volume_m3) VALUES
    (1, 'Bike', 'Cargo bicycle for small urban parcels', 40, 0.15),
    (2, 'Moto', 'Motorcycle / scooter with top box', 50, 0.2),
    (3, 'Van', 'Light commercial van', 800, 4),
    (4, 'Truck', 'Medium / heavy goods vehicle', 5000, 30);

-- Current price: 2.50 € base + 0.40 €/km + 0.30 €/kg (volumetric factor 200)

INSERT INTO pricing_config (pricing_id, fee_base, rate_km, rate_kg, volumetric_factor, set_by, created_at) VALUES
    (1, 2.5, 0.4, 0.3, 200, 1, NOW() - INTERVAL 200 DAY);

INSERT INTO vehicles (vehicle_id, courier_id, type_id, license_plate, model, insurance_expiry_date, inspection_expiry_date, insurance_doc, inspection_doc, approval_status, approved_by, approved_at, docs_updated_at, created_at) VALUES
    (1, 5, 3, 'AA-12-BC', 'Renault Kangoo E-Tech', CURDATE() + INTERVAL 210 DAY, CURDATE() + INTERVAL 160 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'approved', 2, NOW() - INTERVAL 100 DAY, NOW() - INTERVAL 100 DAY, NOW() - INTERVAL 118 DAY),
    (2, 5, 2, '45-XZ-12', 'Honda PCX 125', CURDATE() + INTERVAL 9 DAY, CURDATE() + INTERVAL 120 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'approved', 2, NOW() - INTERVAL 110 DAY, NOW() - INTERVAL 110 DAY, NOW() - INTERVAL 115 DAY),
    (3, 5, 1, 'BIKE-0031', 'Urban Arrow Cargo', CURDATE() + INTERVAL 330 DAY, CURDATE() + INTERVAL 330 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'pending', NULL, NULL, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY),
    (4, 6, 3, '88-QW-31', 'Peugeot Partner', CURDATE() + INTERVAL 95 DAY, CURDATE() + INTERVAL 70 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'approved', 2, NOW() - INTERVAL 85 DAY, NOW() - INTERVAL 85 DAY, NOW() - INTERVAL 89 DAY),
    (5, 6, 4, '12-AB-34', 'Mercedes-Benz Atego 818', CURDATE() + INTERVAL 140 DAY, CURDATE() - INTERVAL 6 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'approved', 2, NOW() - INTERVAL 87 DAY, NOW() - INTERVAL 300 DAY, NOW() - INTERVAL 88 DAY),
    (6, 7, 2, '77-RT-90', 'Yamaha NMAX 125', CURDATE() + INTERVAL 250 DAY, CURDATE() + INTERVAL 250 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'pending', NULL, NULL, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 3 DAY),
    (7, 8, 3, 'AB-55-CD', 'Citroën Berlingo', CURDATE() - INTERVAL 12 DAY, CURDATE() + INTERVAL 40 DAY, 'vehicle_docs/seed_insurance.pdf', 'vehicle_docs/seed_inspection.pdf', 'pending', NULL, NULL, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY);

INSERT INTO products (product_id, client_id, description, category, weight_kg, volume_m3, created_at) VALUES
    (1, 9, 'Laptop Dell XPS 15', 'Electronics', 2.5, 0.012, NOW() - INTERVAL 40 DAY),
    (2, 9, 'Box of engineering books', 'Books', 12, 0.04, NOW() - INTERVAL 40 DAY),
    (3, 9, 'Ergonomic office chair', 'Furniture', 15, 0.3, NOW() - INTERVAL 25 DAY),
    (4, 9, 'Case of Port wine (6 bottles)', 'Food & Beverage', 9, 0.02, NOW() - INTERVAL 12 DAY),
    (5, 9, 'Signed contract documents', 'Documents', 0.3, 0.001, NOW() - INTERVAL 3 DAY),
    (6, 10, 'Smart TV 55"', 'Electronics', 18, 0.25, NOW() - INTERVAL 20 DAY),
    (7, 10, 'Road bicycle', 'Sports', 9.5, 0.5, NOW() - INTERVAL 18 DAY),
    (8, 10, 'Smartphone', 'Electronics', 0.4, 0.002, NOW() - INTERVAL 2 DAY),
    (9, 11, 'Handmade ceramic set', 'Home', 6, 0.05, NOW() - INTERVAL 10 DAY),
    (10, 11, 'Industrial label printer', 'Equipment', 85, 1.2, NOW() - INTERVAL 4 DAY);

INSERT INTO routes (route_id, courier_id, vehicle_id, status, distance_km, started_at, completed_at, created_at) VALUES
    (1, 5, 1, 'completed', 10.75, TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '09:00:00')),
    (2, 6, 4, 'completed', 5.26, TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '15:00:00'), TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '17:00:00'), TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '14:00:00')),
    (3, 5, 2, 'completed', 4.46, TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '10:30:00'), TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '11:30:00'), TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '10:00:00')),
    (4, 6, 4, 'completed', 7.94, TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '09:30:00'), TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '11:00:00'), TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '09:00:00')),
    (5, 5, 1, 'completed', 8.7, TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '11:30:00'), TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '13:00:00'), TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '11:00:00')),
    (6, 6, 5, 'completed', 23.06, TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '08:00:00')),
    (7, 5, 2, 'completed', 10.9, TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '15:30:00'), TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '16:30:00'), TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '15:00:00')),
    (8, 6, 4, 'completed', 2.39, TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '10:30:00'), TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '10:00:00')),
    (9, 5, 1, 'completed', 8.91, TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '13:00:00'), TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '16:00:00'), TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '12:00:00')),
    (10, 6, 4, 'completed', 12.69, TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '09:00:00')),
    (11, 5, 2, 'completed', 4.46, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:15:00'), TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '11:00:00'), TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:00:00')),
    (12, 5, 2, 'completed', 10.75, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '13:00:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '11:00:00')),
    (13, 6, 4, 'completed', 10.74, NOW() - INTERVAL 180 MINUTE, NOW() - INTERVAL 60 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00')),
    (14, 6, 4, 'in_progress', 19.78, NOW() - INTERVAL 240 MINUTE, NULL, NOW() - INTERVAL 300 MINUTE);

-- Sample distances are straight-line distance × 1.3 (orders placed in the app use the OSRM road distance).
-- Prices follow the pricing formula with pricing_config #1.

INSERT INTO orders (order_id, client_id, route_id, pricing_id, origin_lat, origin_long, dest_lat, dest_long, distance_km, total_weight_kg, total_volume_m3, actual_weight_kg, price_eur, rto_fee_eur, status, attempt, delivery_code, code_generated_at, created_at, completed_at) VALUES
    (1001, 10, 1, 1, 41.1778, -8.5979, 41.1844, -8.6963, 10.75, 18, 0.25, NULL, 21.8, NULL, 'completed', 1, '670487', TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 131 DAY, '16:00:00'), TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '11:40:00')),
    (1002, 11, 2, 1, 41.1579, -8.6291, 41.1239, -8.6118, 5.26, 6, 0.05, NULL, 7.6, NULL, 'completed', 1, '116739', TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '14:00:00'), TIMESTAMP(CURDATE() - INTERVAL 126 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '16:30:00')),
    (1003, 9, 3, 1, 41.1778, -8.5979, 41.1486, -8.611, 4.46, 0.3, 0.001, NULL, 4.37, NULL, 'completed', 1, '026225', TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 101 DAY, '15:00:00'), TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '11:10:00')),
    (1004, 10, 4, 1, 41.1239, -8.6118, 41.1778, -8.5979, 7.94, 9.5, 0.5, NULL, 35.68, NULL, 'completed', 1, '777572', TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 96 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '10:40:00')),
    (1005, 9, 5, 1, 41.1778, -8.5979, 41.2357, -8.6199, 8.7, 27, 0.34, NULL, 26.38, NULL, 'completed', 1, '288389', TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '11:00:00'), TIMESTAMP(CURDATE() - INTERVAL 71 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '12:45:00')),
    (1006, 11, 6, 1, 41.144, -8.5322, 41.0072, -8.6411, 23.06, 85, 1.2, NULL, 83.72, NULL, 'completed', 1, '256787', TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '08:00:00'), TIMESTAMP(CURDATE() - INTERVAL 63 DAY, '17:00:00'), TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '11:30:00')),
    (1007, 10, 7, 1, 41.1778, -8.5979, 41.1886, -8.4987, 10.9, 0.4, 0.002, NULL, 6.98, NULL, 'completed', 1, '234053', TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '15:00:00'), TIMESTAMP(CURDATE() - INTERVAL 41 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '16:10:00')),
    (1008, 9, 8, 1, 41.1486, -8.611, 41.1579, -8.6291, 2.39, 18, 0.04, NULL, 8.86, NULL, 'completed', 1, '146316', TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 36 DAY, '18:00:00'), TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '11:40:00')),
    (1009, 9, 9, 1, 41.1778, -8.5979, 41.1486, -8.611, 4.46, 2.5, 0.012, NULL, 5.03, NULL, 'completed', 1, '772246', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '15:00:00')),
    (1010, 9, 9, 1, 41.1778, -8.5979, 41.1579, -8.6291, 4.45, 12, 0.04, NULL, 7.88, NULL, 'completed', 1, '107473', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '12:00:00'), TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '16:00:00')),
    (1011, 10, 10, 1, 41.1844, -8.6963, 41.1239, -8.6118, 12.69, 18, 0.25, NULL, 22.58, NULL, 'completed', 1, '709570', TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '11:00:00'), TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '12:00:00')),
    (1012, 9, 11, 1, 41.1486, -8.611, 41.1778, -8.5979, 4.46, 9, 0.02, NULL, 6.98, NULL, 'completed', 1, '776646', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:00:00'), TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '11:00:00')),
    (1013, 10, 12, 1, 41.1778, -8.5979, 41.1844, -8.6963, 10.75, 0.8, 0.004, NULL, 7.04, NULL, 'completed', 1, '935518', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '11:00:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '13:00:00')),
    (1014, 11, NULL, 1, 41.1579, -8.6291, 41.0072, -8.6411, 21.82, 12, 0.1, NULL, 17.23, NULL, 'pending', 2, NULL, NULL, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:00:00'), NULL),
    (1015, 11, 13, 1, 41.144, -8.5322, 41.1579, -8.6291, 10.74, 6, 0.05, NULL, 9.8, NULL, 'completed', 1, '571858', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00'), TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:00:00'), NOW() - INTERVAL 60 MINUTE),
    (1016, 9, 14, 1, 41.1778, -8.5979, 41.2357, -8.6199, 8.7, 24, 0.32, NULL, 25.18, NULL, 'in_progress', 1, '091161', NOW() - INTERVAL 300 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00'), NULL),
    (1017, 11, 14, 1, 41.1486, -8.5856, 41.1886, -8.4987, 11.08, 6, 0.05, 14, 9.93, 5.63, 'rto_hold', 1, '619176', NOW() - INTERVAL 300 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:00:00'), NULL),
    (1018, 9, NULL, 1, 41.1778, -8.5979, 41.144, -8.5322, 8.66, 2.8, 0.013, NULL, 6.8, NULL, 'pending', 1, NULL, NULL, NOW() - INTERVAL 180 MINUTE, NULL),
    (1019, 10, NULL, 1, 41.1486, -8.5856, 41.1886, -8.4987, 11.08, 9.5, 0.5, NULL, 36.93, NULL, 'pending', 1, NULL, NULL, NOW() - INTERVAL 120 MINUTE, NULL),
    (1020, 11, NULL, 1, 41.2357, -8.6199, 41.1778, -8.5979, 8.7, 85, 1.2, NULL, 77.98, NULL, 'pending', 1, NULL, NULL, NOW() - INTERVAL 75 MINUTE, NULL),
    (1021, 10, NULL, 1, 41.1239, -8.6118, 41.1778, -8.5979, 7.94, 0.4, 0.002, NULL, 5.8, NULL, 'pending', 1, NULL, NULL, NOW() - INTERVAL 40 MINUTE, NULL),
    (1022, 9, NULL, 1, 41.1778, -8.5979, 41.1579, -8.6291, 4.45, 12, 0.04, NULL, 7.88, NULL, 'awaiting_payment', 1, NULL, NULL, NOW() - INTERVAL 20 MINUTE, NULL);

INSERT INTO order_products (order_id, product_id, quantity) VALUES
    (1001, 6, 1),
    (1002, 9, 1),
    (1003, 5, 1),
    (1004, 7, 1),
    (1005, 3, 1),
    (1005, 2, 1),
    (1006, 10, 1),
    (1007, 8, 1),
    (1008, 4, 2),
    (1009, 1, 1),
    (1010, 2, 1),
    (1011, 6, 1),
    (1012, 4, 1),
    (1013, 8, 2),
    (1014, 9, 2),
    (1015, 9, 1),
    (1016, 3, 1),
    (1016, 4, 1),
    (1017, 9, 1),
    (1018, 5, 1),
    (1018, 1, 1),
    (1019, 7, 1),
    (1020, 10, 1),
    (1021, 8, 1),
    (1022, 2, 1);

INSERT INTO proofs_of_delivery (order_id, pod_type, file_path, recipient_name, code_verified, submitted_by, submitted_at) VALUES
    (1001, 'signature', 'pod/seed_signature.png', 'Helena Sousa', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '11:40:00')),
    (1002, 'photo', 'pod/seed_photo.jpg', 'Left at reception', 1, 6, TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '16:30:00')),
    (1003, 'signature', 'pod/seed_signature.png', 'Carla Rodrigues', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '11:10:00')),
    (1004, 'signature', 'pod/seed_signature.png', 'Rui Pinto', 1, 6, TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '10:40:00')),
    (1005, 'photo', 'pod/seed_photo.jpg', 'Neighbour (door 3A)', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '12:45:00')),
    (1006, 'signature', 'pod/seed_signature.png', 'Marta Silva', 1, 6, TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '11:30:00')),
    (1007, 'signature', 'pod/seed_signature.png', 'João Pereira', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '16:10:00')),
    (1008, 'photo', 'pod/seed_photo.jpg', 'Left with concierge', 1, 6, TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '11:40:00')),
    (1009, 'signature', 'pod/seed_signature.png', 'Luís Moreira', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '15:00:00')),
    (1010, 'photo', 'pod/seed_photo.jpg', 'Left at reception', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '16:00:00')),
    (1011, 'signature', 'pod/seed_signature.png', 'Helena Sousa', 1, 6, TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '12:00:00')),
    (1012, 'signature', 'pod/seed_signature.png', 'Carla Rodrigues', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '11:00:00')),
    (1013, 'photo', 'pod/seed_photo.jpg', 'Neighbour (door 2B)', 1, 5, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '13:00:00')),
    (1015, 'signature', 'pod/seed_signature.png', 'Rita Gomes', 1, 6, NOW() - INTERVAL 60 MINUTE);

INSERT INTO order_status_history (order_id, changed_by, old_status, new_status, note, changed_at) VALUES
    (1001, 10, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 131 DAY, '16:00:00')),
    (1001, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 131 DAY, '16:00:00') + INTERVAL 2 MINUTE),
    (1001, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '09:00:00')),
    (1001, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '10:00:00')),
    (1001, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 130 DAY, '11:40:00')),
    (1002, 11, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 126 DAY, '10:00:00')),
    (1002, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 126 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1002, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '14:00:00')),
    (1002, 6, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '15:00:00')),
    (1002, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 125 DAY, '16:30:00')),
    (1003, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 101 DAY, '15:00:00')),
    (1003, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 101 DAY, '15:00:00') + INTERVAL 2 MINUTE),
    (1003, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '10:00:00')),
    (1003, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '10:30:00')),
    (1003, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 100 DAY, '11:10:00')),
    (1004, 10, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 96 DAY, '12:00:00')),
    (1004, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 96 DAY, '12:00:00') + INTERVAL 2 MINUTE),
    (1004, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '09:00:00')),
    (1004, 6, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '09:30:00')),
    (1004, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 95 DAY, '10:40:00')),
    (1005, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 71 DAY, '09:00:00')),
    (1005, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 71 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1005, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '11:00:00')),
    (1005, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '11:30:00')),
    (1005, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 70 DAY, '12:45:00')),
    (1006, 11, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 63 DAY, '17:00:00')),
    (1006, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 63 DAY, '17:00:00') + INTERVAL 2 MINUTE),
    (1006, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '08:00:00')),
    (1006, 6, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '09:00:00')),
    (1006, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 62 DAY, '11:30:00')),
    (1007, 10, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 41 DAY, '10:00:00')),
    (1007, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 41 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1007, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '15:00:00')),
    (1007, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '15:30:00')),
    (1007, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 40 DAY, '16:10:00')),
    (1008, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 36 DAY, '18:00:00')),
    (1008, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 36 DAY, '18:00:00') + INTERVAL 2 MINUTE),
    (1008, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '10:00:00')),
    (1008, 6, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '10:30:00')),
    (1008, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 35 DAY, '11:40:00')),
    (1009, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '09:00:00')),
    (1009, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1009, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '12:00:00')),
    (1009, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '13:00:00')),
    (1009, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '15:00:00')),
    (1010, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '10:00:00')),
    (1010, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1010, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '12:00:00')),
    (1010, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '13:00:00')),
    (1010, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 8 DAY, '16:00:00')),
    (1011, 10, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '11:00:00')),
    (1011, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '11:00:00') + INTERVAL 2 MINUTE),
    (1011, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '09:00:00')),
    (1011, 6, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '10:00:00')),
    (1011, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '12:00:00')),
    (1012, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '09:00:00')),
    (1012, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1012, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:00:00')),
    (1012, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '10:15:00')),
    (1012, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '11:00:00')),
    (1013, 10, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:00:00')),
    (1013, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1013, 5, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '11:00:00')),
    (1013, 5, 'initiated', 'in_progress', 'Picked up — in transit', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '12:00:00')),
    (1013, 5, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '13:00:00')),
    (1014, 11, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:00:00')),
    (1014, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:00:00') + INTERVAL 2 MINUTE),
    (1014, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '15:00:00')),
    (1014, 6, 'initiated', 'pending', 'Recipient absent — back to available orders (attempt 2)', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '16:00:00')),
    (1015, 11, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:00:00')),
    (1015, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:00:00') + INTERVAL 2 MINUTE),
    (1015, 6, 'pending', 'initiated', 'Accepted by courier', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00')),
    (1015, 6, 'initiated', 'in_progress', 'Picked up — in transit', NOW() - INTERVAL 180 MINUTE),
    (1015, 6, 'in_progress', 'completed', 'Delivered (e-POD submitted, code verified)', NOW() - INTERVAL 60 MINUTE),
    (1016, 9, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00')),
    (1016, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1016, 6, 'pending', 'initiated', 'Accepted by courier', NOW() - INTERVAL 300 MINUTE),
    (1016, 6, 'initiated', 'in_progress', 'Picked up — in transit', NOW() - INTERVAL 240 MINUTE),
    (1017, 11, NULL, 'awaiting_payment', 'Order placed', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:00:00')),
    (1017, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1017, 6, 'pending', 'initiated', 'Accepted by courier', NOW() - INTERVAL 300 MINUTE),
    (1017, 6, 'initiated', 'in_progress', 'Picked up — in transit', NOW() - INTERVAL 240 MINUTE),
    (1017, 6, 'in_progress', 'rto_hold', 'Real weight 14 kg exceeds declared 6 kg — Return to Origin hold, waiting for client payment', NOW() - INTERVAL 200 MINUTE),
    (1018, 9, NULL, 'awaiting_payment', 'Order placed', NOW() - INTERVAL 180 MINUTE),
    (1018, 9, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', NOW() - INTERVAL 180 MINUTE + INTERVAL 2 MINUTE),
    (1019, 10, NULL, 'awaiting_payment', 'Order placed', NOW() - INTERVAL 120 MINUTE),
    (1019, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', NOW() - INTERVAL 120 MINUTE + INTERVAL 2 MINUTE),
    (1020, 11, NULL, 'awaiting_payment', 'Order placed', NOW() - INTERVAL 75 MINUTE),
    (1020, 11, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', NOW() - INTERVAL 75 MINUTE + INTERVAL 2 MINUTE),
    (1021, 10, NULL, 'awaiting_payment', 'Order placed', NOW() - INTERVAL 40 MINUTE),
    (1021, 10, 'awaiting_payment', 'pending', 'Payment confirmed (MockGateway)', NOW() - INTERVAL 40 MINUTE + INTERVAL 2 MINUTE),
    (1022, 9, NULL, 'awaiting_payment', 'Order placed', NOW() - INTERVAL 20 MINUTE);

INSERT INTO vehicle_alerts (alert_id, vehicle_id, alert_type, message, resolved_by, created_at, resolved_at) VALUES
    (1, 3, 'doc_updated', 'New vehicle registered with insurance and inspection documents.', NULL, NOW() - INTERVAL 1 DAY, NULL),
    (2, 5, 'inspection_expired', 'Inspection certificate expired.', NULL, NOW() - INTERVAL 6 DAY, NULL),
    (3, 2, 'expiring_soon', 'Insurance expires in less than 30 days.', NULL, NOW() - INTERVAL 2 DAY, NULL),
    (4, 7, 'insurance_expired', 'Submitted insurance certificate is already expired.', NULL, NOW() - INTERVAL 1 DAY, NULL),
    (5, 6, 'doc_updated', 'New vehicle registered with insurance and inspection documents.', NULL, NOW() - INTERVAL 3 DAY, NULL);

INSERT INTO payments (order_id, payment_type, amount_eur, currency, gateway_payment_id, payment_url, status, created_at, paid_at) VALUES
    (1001, 'order', 21.8, 'EUR', 'seed-1001', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 131 DAY, '16:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 131 DAY, '16:00:00') + INTERVAL 2 MINUTE),
    (1002, 'order', 7.6, 'EUR', 'seed-1002', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 126 DAY, '10:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 126 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1003, 'order', 4.37, 'EUR', 'seed-1003', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 101 DAY, '15:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 101 DAY, '15:00:00') + INTERVAL 2 MINUTE),
    (1004, 'order', 35.68, 'EUR', 'seed-1004', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 96 DAY, '12:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 96 DAY, '12:00:00') + INTERVAL 2 MINUTE),
    (1005, 'order', 26.38, 'EUR', 'seed-1005', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 71 DAY, '09:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 71 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1006, 'order', 83.72, 'EUR', 'seed-1006', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 63 DAY, '17:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 63 DAY, '17:00:00') + INTERVAL 2 MINUTE),
    (1007, 'order', 6.98, 'EUR', 'seed-1007', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 41 DAY, '10:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 41 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1008, 'order', 8.86, 'EUR', 'seed-1008', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 36 DAY, '18:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 36 DAY, '18:00:00') + INTERVAL 2 MINUTE),
    (1009, 'order', 5.03, 'EUR', 'seed-1009', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '09:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1010, 'order', 7.88, 'EUR', 'seed-1010', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '10:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1011, 'order', 22.58, 'EUR', 'seed-1011', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '11:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '11:00:00') + INTERVAL 2 MINUTE),
    (1012, 'order', 6.98, 'EUR', 'seed-1012', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '09:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1013, 'order', 7.04, 'EUR', 'seed-1013', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1014, 'order', 17.23, 'EUR', 'seed-1014', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:00:00') + INTERVAL 2 MINUTE),
    (1015, 'order', 9.8, 'EUR', 'seed-1015', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:00:00') + INTERVAL 2 MINUTE),
    (1016, 'order', 25.18, 'EUR', 'seed-1016', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '09:00:00') + INTERVAL 2 MINUTE),
    (1017, 'order', 9.93, 'EUR', 'seed-1017', NULL, 'paid', TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:00:00') + INTERVAL 1 MINUTE, TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '10:00:00') + INTERVAL 2 MINUTE),
    (1017, 'rto_fee', 5.63, 'EUR', NULL, NULL, 'pending', NOW() - INTERVAL 200 MINUTE, NULL),
    (1018, 'order', 6.8, 'EUR', 'seed-1018', NULL, 'paid', NOW() - INTERVAL 180 MINUTE + INTERVAL 1 MINUTE, NOW() - INTERVAL 180 MINUTE + INTERVAL 2 MINUTE),
    (1019, 'order', 36.93, 'EUR', 'seed-1019', NULL, 'paid', NOW() - INTERVAL 120 MINUTE + INTERVAL 1 MINUTE, NOW() - INTERVAL 120 MINUTE + INTERVAL 2 MINUTE),
    (1020, 'order', 77.98, 'EUR', 'seed-1020', NULL, 'paid', NOW() - INTERVAL 75 MINUTE + INTERVAL 1 MINUTE, NOW() - INTERVAL 75 MINUTE + INTERVAL 2 MINUTE),
    (1021, 'order', 5.8, 'EUR', 'seed-1021', NULL, 'paid', NOW() - INTERVAL 40 MINUTE + INTERVAL 1 MINUTE, NOW() - INTERVAL 40 MINUTE + INTERVAL 2 MINUTE);

INSERT INTO dispatch_offers (offer_id, order_id, courier_id, distance_km, status, offered_at, expires_at, responded_at) VALUES
    (1, 1018, 6, 3.1, 'declined', NOW() - INTERVAL 178 MINUTE, NOW() - INTERVAL 177 MINUTE, NOW() - INTERVAL 177 MINUTE - INTERVAL 30 SECOND),
    (2, 1014, 5, 2.4, 'expired', TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:05:00'), TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '14:06:00'), NULL);

-- End of script
