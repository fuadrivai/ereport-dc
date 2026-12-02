ALTER TABLE stakeholder_survey_responses
  ADD COLUMN class_id INT NULL AFTER student_id,
  ADD COLUMN tahun_id INT NULL AFTER class_id,
  ADD KEY idx_response_class_year (class_id, tahun_id);
