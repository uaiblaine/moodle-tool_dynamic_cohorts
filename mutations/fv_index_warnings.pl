# FV: index.php warns about rules its user may not manage.
s{rules_page::rules_managed_in\(\$context\) as \$rule}{rules_page::rules_in(\$context) as \$rule}s;
