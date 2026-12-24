# IR: a run marks broken a rule edited since it read it.
s{(string \$reason, \?string \$error = null\): void \{\n\s+if \()!self::is_unchanged\(\$stored\)}{$1false}s;
