# EM: a bulk delete is written without asking the membership write guard.
s{\n                foreach \(\$userids as \$removeduserid\) \{\n                    if \(\!self::claim_membership_write\(\$rule, \(int\) \$removeduserid\)\) \{\n                        return;\n                    \}\n                \}\n}{\n}s;
