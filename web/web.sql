-- CoCo API 数据库表结构
-- MySQL 5.7+ / 8.0+

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ─── 用户表 ───
CREATE TABLE IF NOT EXISTS `users` (
    `id`         CHAR(36)    NOT NULL COMMENT 'UUID',
    `uid`        INT         NOT NULL AUTO_INCREMENT COMMENT '序列号',
    `username`   VARCHAR(64) NOT NULL,
    `email`      VARCHAR(255) NOT NULL,
    `password`   VARCHAR(255) NOT NULL,
    `nickname`   VARCHAR(64) NOT NULL DEFAULT '',
    `avatar`     VARCHAR(512) NOT NULL DEFAULT '',
    `bio`        TEXT        NULL,
    `credits`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `is_admin`   TINYINT(1)  NOT NULL DEFAULT 0,
    `status`     ENUM('active','banned','deleted') NOT NULL DEFAULT 'active',
    `created_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_uid` (`uid`),
    UNIQUE KEY `uk_username` (`username`),
    UNIQUE KEY `uk_email` (`email`),
    KEY `idx_status` (`status`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户';

-- ─── 积分交易记录 ───
CREATE TABLE IF NOT EXISTS `credit_transactions` (
    `id`            CHAR(36)    NOT NULL,
    `order_no`      VARCHAR(18) NOT NULL DEFAULT '' COMMENT '订单号',
    `user_id`       CHAR(36)    NOT NULL,
    `amount`        DECIMAL(10,2) NOT NULL COMMENT '正=充值 负=消耗',
    `balance_after` DECIMAL(10,2) NOT NULL,
    `action`        VARCHAR(32) NOT NULL COMMENT 'recharge, chat, stt, tts, admin_adjust',
    `description`   VARCHAR(255) NOT NULL DEFAULT '',
    `admin_id`      CHAR(36)    NULL COMMENT '管理操作时的管理员ID',
    `created_at`    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_user` (`user_id`),
    KEY `idx_action` (`action`),
    KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='积分交易记录';

-- ─── 充值订单 ───
CREATE TABLE IF NOT EXISTS `recharge_orders` (
    `id`          CHAR(36)     NOT NULL,
    `order_no`    VARCHAR(18)  NOT NULL COMMENT '充值订单号',
    `user_id`     CHAR(36)     NOT NULL,
    `amount`      DECIMAL(10,2) NOT NULL,
    `status`      ENUM('pending','paid','closed') NOT NULL DEFAULT 'pending',
    `trade_no`    VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '支付宝交易号',
    `qr_code`     TEXT         NULL     COMMENT '支付URL',
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at`  DATETIME     NULL     COMMENT '过期时间',
    `paid_at`     DATETIME     NULL,
    PRIMARY KEY (`id`),
    KEY `idx_order_no` (`order_no`),
    KEY `idx_user` (`user_id`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='充值订单';

-- ─── 大模型配置 ───
CREATE TABLE IF NOT EXISTS `ai_models` (
    `id`          CHAR(36)     NOT NULL,
    `name`        VARCHAR(64)  NOT NULL COMMENT '名称',
    `model`       VARCHAR(64)  NOT NULL COMMENT '模型标识',
    `url`         VARCHAR(512) NOT NULL COMMENT '接口地址',
    `api_key`     VARCHAR(255) NOT NULL DEFAULT '' COMMENT '密钥',
    `price`       DECIMAL(10,2) NOT NULL DEFAULT 0.01 COMMENT '每次价格（积分）',
    `status`      TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0关1开',
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='大模型配置';

SET FOREIGN_KEY_CHECKS = 1;
