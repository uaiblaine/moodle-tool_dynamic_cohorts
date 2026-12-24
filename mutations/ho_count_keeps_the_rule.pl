# HO: a failed count of matching users marks the rule broken and disables it.
s{            self\:\:trigger_matching_failed_event\(\$rule\, \$exception\-\>getMessage\(\)\)\;
            return 0\;}{            self::trigger_matching_failed_event(\$rule, \$exception->getMessage());
            \$rule->mark_broken(rule::BROKEN_MATCHING_FAILED);
            return 0;}s;
