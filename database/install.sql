CREATE TABLE IF NOT EXISTS push_subscriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  endpoint_hash CHAR(64) NOT NULL,
  endpoint TEXT NOT NULL,
  p256dh VARCHAR(255) NOT NULL,
  auth VARCHAR(255) NOT NULL,
  preferences_json LONGTEXT NOT NULL,
  user_agent VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  disabled_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY push_subscriptions_endpoint_hash_unique (endpoint_hash),
  KEY push_subscriptions_disabled_at_index (disabled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS feed_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  category VARCHAR(20) NOT NULL,
  source_id CHAR(64) NOT NULL,
  title VARCHAR(255) NOT NULL,
  url TEXT NOT NULL,
  published_at DATETIME NULL,
  content_hash CHAR(64) NOT NULL,
  notified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY feed_items_source_id_unique (source_id),
  KEY feed_items_category_index (category),
  KEY feed_items_published_at_index (published_at),
  KEY feed_items_notified_at_index (notified_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  feed_item_id BIGINT UNSIGNED NOT NULL,
  subscription_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(40) NOT NULL,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY notification_logs_feed_item_id_index (feed_item_id),
  KEY notification_logs_subscription_id_index (subscription_id),
  KEY notification_logs_status_index (status),
  CONSTRAINT notification_logs_feed_item_id_foreign
    FOREIGN KEY (feed_item_id) REFERENCES feed_items(id)
    ON DELETE CASCADE,
  CONSTRAINT notification_logs_subscription_id_foreign
    FOREIGN KEY (subscription_id) REFERENCES push_subscriptions(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
