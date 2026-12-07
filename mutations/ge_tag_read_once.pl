# GE: a stored list with repeated tags is read with every repeat.
s{return array_values\(array_unique\(self::positive_ids\(\$this->get_config_data\(\)\['tags'\] \?\? null\) \?\? \[\]\)\);}{return self::positive_ids(\$this->get_config_data()['tags'] ?? null) ?? [];}s;
