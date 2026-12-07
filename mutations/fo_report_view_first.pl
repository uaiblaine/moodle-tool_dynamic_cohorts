# FO: the matching-users report builds the rule's conditions for a viewer it then refuses.
s{\n        if \(!\$this->can_view\(\)\) \{\n            \$rule = null;\n        \}\n}{\n}s;
