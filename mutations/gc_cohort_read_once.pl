# GC: a stored list with repeated cohorts is read with every repeat.
s{return array_values\(array_unique\(self::positive_ids\(\$this->get_config_data\(\)\[\$this->get_cohort_field\(\)\] \?\? \[\]\) \?\? \[\]\)\);}{return self::positive_ids(\$this->get_config_data()[\$this->get_cohort_field()] ?? []) ?? [];}s;
