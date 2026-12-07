# EQ: a rule save takes no lock: two concurrent saves can bind two rules to one cohort or close a loop.
s{\n        \$lock = self::get_save_lock\(\);\n}{\n        \$lock = new class { public function release(): void {} };\n}s;
