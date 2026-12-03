ALTER TABLE stakeholder_survey_responses
  ADD COLUMN response_snapshot LONGTEXT NULL AFTER submitted_at;
