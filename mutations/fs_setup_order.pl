# FS: the rules page is set up for the context before its user is refused.
s#\n        require_login\(\);\n        rule_access::require_manage\(\$context\);\n#\n        require_login();\n#s;
s#\n        return \$context;\n    \}\n\n    /\*\*\n     \* Rules the page lists in a context:#\n        rule_access::require_manage(\$context);\n\n        return \$context;\n    }\n\n    /**\n     * Rules the page lists in a context:#s;
