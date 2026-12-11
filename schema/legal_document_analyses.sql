CREATE TABLE IF NOT EXISTS legal_document_analyses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    specialization_id BIGINT UNSIGNED NULL,
    source_filename VARCHAR(255) NOT NULL,
    analysis JSON NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY legal_document_analyses_user_created_index (user_id, created_at),
    KEY legal_document_analyses_specialization_index (specialization_id),
    CONSTRAINT legal_document_analyses_user_fk
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT legal_document_analyses_specialization_fk
        FOREIGN KEY (specialization_id) REFERENCES specializations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
