ALTER TABLE stakeholder_survey_responses
  ADD COLUMN report_type ENUM('MIDTERM','FINAL') NULL AFTER survey_id,
  ADD COLUMN semester TINYINT UNSIGNED NULL AFTER report_type;

UPDATE stakeholder_survey_responses r
JOIN stakeholder_surveys s ON s.id = r.survey_id
JOIN tahun t ON t.id = s.tahun_id
SET r.report_type = s.report_type,
    r.semester = CAST(RIGHT(t.tahun, 1) AS UNSIGNED)
WHERE r.report_type IS NULL OR r.semester IS NULL;
