# EP: a rule whose cohort membership conditions close a loop through other rules is saved.
s{\n            if \(rule_graph::closes_cycle\(\(int\) \(\$formdata->id \?\? 0\), \(int\) \$formdata->cohortid, \$targets\)\) \{\n                throw new moodle_exception\('rulecycle', 'tool_dynamic_cohorts'\);\n            \}\n}{\n}s;
