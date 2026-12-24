# IS: a run keeps the count of the old conditions for a rule edited meanwhile.
s{(edited during the reads[^\n]*\n\s+if \()!self::is_unchanged\(\$stored\)}{$1false}s;
