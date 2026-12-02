ALTER TABLE stakeholder_survey_questions
  MODIFY COLUMN question_type ENUM('RATING','RADIO','CHECKBOX','ESSAY','RATING_MATRIX') NOT NULL,
  ADD COLUMN comment_prompt TEXT NULL AFTER question_indonesian,
  ADD COLUMN comment_prompt_indonesian TEXT NULL AFTER comment_prompt;

CREATE TABLE IF NOT EXISTS stakeholder_survey_question_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  question_id INT UNSIGNED NOT NULL,
  item_label VARCHAR(255) NOT NULL,
  item_label_indonesian VARCHAR(255) NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_question_item_order (question_id, sort_order),
  CONSTRAINT fk_survey_question_item FOREIGN KEY (question_id) REFERENCES stakeholder_survey_questions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS stakeholder_survey_matrix_answers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  response_id INT UNSIGNED NOT NULL,
  question_item_id INT UNSIGNED NOT NULL,
  rating_value TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_response_question_item (response_id, question_item_id),
  KEY idx_matrix_answer_item (question_item_id),
  CONSTRAINT fk_survey_matrix_answer_response FOREIGN KEY (response_id) REFERENCES stakeholder_survey_responses(id) ON DELETE CASCADE,
  CONSTRAINT fk_survey_matrix_answer_item FOREIGN KEY (question_item_id) REFERENCES stakeholder_survey_question_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
