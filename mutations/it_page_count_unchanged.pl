# IT: the rules page keeps the count of the old conditions for a rule edited meanwhile.
s{if \(self::is_unchanged\(\$rule->to_record\(\)\)\) \{}{if (true) \{}s;
