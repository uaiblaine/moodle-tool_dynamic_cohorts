# IF: a cohort name reaches the options of the cohort membership form raw.
s{\$this\-\>allcohorts\[\$cohort\-\>id\] \= cohort_manager\:\:get_formatted_name\(\$cohort\)\;}{\$this->allcohorts[\$cohort->id] = \$cohort->name;}s;
