# FJ: The condition modal checks the scope without recording it first.
s{            \$condition->record_scope\(\);\n            \$errors = \$condition->validate_scope\(\);}{            \$errors = \$condition->validate_scope();}s;
