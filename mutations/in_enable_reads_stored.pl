# IN: enabling a rule goes by its cached conditions.
s{empty\(\$rule\-\>read_condition_records\(\)\)}{empty(\$rule->get_condition_records())}s;
