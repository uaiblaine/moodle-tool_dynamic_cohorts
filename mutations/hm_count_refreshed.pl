# HM: a full run leaves the count of matching users as it was.
s{\-\>set\(\$rule\-\>get\(\'id\'\)\, \$members \+ count\(\$userstoadd\) \- count\(\$userstodelete\)\)\;}{->get(\$rule->get('id'));}s;
