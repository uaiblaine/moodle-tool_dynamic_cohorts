# HT: a deletion takes the rule's conditions from the cache and leaves the others behind.
s{                \$conditions \= \$rule\-\>read_condition_records\(\)\;

                \/\/ Read before}{                \$conditions = \$rule->get_condition_records();

                // Read before}s;
