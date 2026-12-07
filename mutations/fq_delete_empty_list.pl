# FQ: delete_rules answers an empty list as done.
s{\n        if \(empty\(\$ruleids\)\) \{\n            throw new invalid_parameter_exception\(.No rule to delete\..\);\n        \}\n}{\n}s;
