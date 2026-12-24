# HA: a TypeError from a condition's SQL escapes while a rule is processed.
s{        \} catch \(\\Throwable \$exception\) \{
            self\:\:trigger_matching_failed_event\(\$rule\, \$exception\-\>getMessage\(\)\)\;
            \$rule\-\>mark_broken\(rule\:\:BROKEN_MATCHING_FAILED\)\;
            return\;}{        \} catch (\\Exception \$exception) \{
            self::trigger_matching_failed_event(\$rule, \$exception->getMessage());
            \$rule->mark_broken(rule::BROKEN_MATCHING_FAILED);
            return;}s;
