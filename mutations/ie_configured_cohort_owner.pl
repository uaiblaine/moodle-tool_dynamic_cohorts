# IE: a cohort another plugin owns does not break the condition.
s{        \$where \= \"c\.id \{\$insql\} AND \{\$ownersql\}\"\;
        \$params \+\= \$ownerparams\;}{        \$where = "c.id \{\$insql\}";}s;
