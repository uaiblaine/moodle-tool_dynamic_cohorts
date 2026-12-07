# GV: the toggle saves the rule it read before the save lock, putting back a cohort another save changed.
s{\n(\s+)self::require_rule\(\$ruleid\);\n(\s+)\$lock = rule_manager::get_save_lock\(\);}{\n$1\$read = self::require_rule(\$ruleid);\n$2\$lock = rule_manager::get_save_lock();}s;
s{return self::toggle_locked\(\$ruleid\);}{return self::toggle_locked(\$ruleid, \$read);}s;
s{private static function toggle_locked\(int \$ruleid\): array \{\n(\s+)\[\$rule, \$context\] = self::require_rule\(\$ruleid\);}{private static function toggle_locked(int \$ruleid, array \$read = []): array \{\n${1}[\$rule, \$context] = \$read;}s;
