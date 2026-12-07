# GW: a deletion that waited for the save lock deletes rules moved out of the caller's reach meanwhile.
s{\$rulestodelete\[\] = self::require_rule\(\(int\) \$ruleid\)\[0\];}{\$rulestodelete[] = rule::get_record(['id' => (int) \$ruleid]);}s;
