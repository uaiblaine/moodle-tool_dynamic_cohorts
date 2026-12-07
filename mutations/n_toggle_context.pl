# N: decide the rules services (require_rule()) in the system context.
s{\n        \$context = rule_access::context_for\(\$rule\);\n}{\n        \$context = \\core\\context\\system::instance();\n}s;
