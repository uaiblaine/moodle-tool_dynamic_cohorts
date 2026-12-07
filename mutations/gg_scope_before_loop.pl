# GG: the loop check answers before the conditions are refused for being out of scope.
s{\n\s+condition_manager::validate_form\(\$formdata, \$storedrule\);\n}{\n}s;
