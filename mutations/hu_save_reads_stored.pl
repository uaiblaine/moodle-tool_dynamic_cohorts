# HU: a save compares the submitted conditions with cached ones.
s{\$stored \= \$rule \!\=\= null \? \$rule\-\>read_condition_records\(\) \: \[\]\;}{\$stored = \$rule !== null ? \$rule->get_condition_records() : [];}s;
