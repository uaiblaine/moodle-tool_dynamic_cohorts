# ER: the alert goes to holders of ANY capability that manages rules, not of all of them.
s{array_intersect_key\(\$holders, \$found\)}{\$holders + \$found}s;
