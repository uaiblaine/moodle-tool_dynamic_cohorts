# FR: delete_rules deletes a rule named twice twice.
s{array_values\(array_unique\(array_map\(.intval., \$params\[.ruleids.\]\)\)\)}{\$params['ruleids']}s;
