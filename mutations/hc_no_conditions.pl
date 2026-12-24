# HC: an enabled rule with no conditions is evaluated.
s{        if \(empty\(\$conditions\)\) \{
            return\;
        \}

        if \(\$rule\-\>is_broken\(true}{        if (\$rule->is_broken(true}s;
