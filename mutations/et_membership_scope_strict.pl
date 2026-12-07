# ET: The category check of cohort membership truncates the posted ids with intval().
s{\$ids = self::positive_ids\(\$this->get_config_data\(\)\[\$this->get_cohort_field\(\)\] \?\? \[\]\);\n        if \(\$ids === null\) \{}{\$ids = array_map('intval', (array) (\$this->get_config_data()[\$this->get_cohort_field()] ?? []));\n        if (\$ids === null) \{}s;
