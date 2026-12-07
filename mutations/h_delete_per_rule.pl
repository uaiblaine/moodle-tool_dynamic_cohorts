# H: drop the per-rule access check of the rules services (require_rule(), shared by delete_rules() and toggle_status()).
s{\n        rule_access::require_manage\(\$context\);\n}{\n}s;
