ALTER TABLE stakeholder_survey_questions
  ADD COLUMN question_indonesian TEXT NULL AFTER question;

ALTER TABLE stakeholder_survey_question_options
  ADD COLUMN option_label_indonesian VARCHAR(255) NULL AFTER option_label;
