ALTER TABLE stakeholder_surveys
  ADD COLUMN start_date DATE NULL AFTER description,
  ADD COLUMN end_date DATE NULL AFTER start_date;
