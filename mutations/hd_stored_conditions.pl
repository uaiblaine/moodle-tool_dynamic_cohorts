# HD: processing takes a rule's conditions from the cache.
s{        \$conditions \= \$rule\-\>read_condition_records\(\)\;
        if \(empty\(\$conditions\)\) \{
            return\;}{        \$conditions = \$rule->get_condition_records();
        if (empty(\$conditions)) \{
            return;}s;
