# GO: a save that waited for the lock acts on the rule and cohort as they were before it.
s{\$storedrule = self::require_save_allowed\(\$formdata\);}{\$storedrule = rule::get_record(['id' => (int) (\$formdata->id ?? 0)]) ?: null;}s;
