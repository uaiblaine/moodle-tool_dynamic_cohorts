# AB: drop the page's access check.
s{\n        require_login\(\);\n        rule_access::require_manage\(\$context\);\n}{\n        require_login();\n}s;
