# FH: A cohort field's category is checked against the categories the current user may see (the earlier code).
s{if \(\$contextid === null \|\| self::category_context_label\(\$contextid\) === null\) \{}{if (!array_key_exists(\$fieldvalue, \$this->get_category_options())) \{}s;
