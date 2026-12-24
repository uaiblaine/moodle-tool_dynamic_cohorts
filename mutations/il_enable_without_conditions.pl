# IL: a rule with no conditions is enabled.
s{if \(\$newvalue \&\& empty\(\$rule\-\>read_condition_records\(\)\)\) \{}{if (false) \{}s;
