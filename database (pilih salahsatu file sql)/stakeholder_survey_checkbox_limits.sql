ALTER TABLE stakeholder_survey_questions
  ADD COLUMN min_choices INT UNSIGNED NULL AFTER max_length,
  ADD COLUMN max_choices INT UNSIGNED NULL AFTER min_choices;
