-- Apply once to an existing fitness_center database created before this change.
USE fitness_center;
ALTER TABLE pt_profiles
  ADD COLUMN date_of_birth DATE NULL AFTER experience_years,
  ADD COLUMN gender ENUM('Male','Female','Other') NULL AFTER date_of_birth;
