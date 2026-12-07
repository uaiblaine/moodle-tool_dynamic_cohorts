# EK: a one-by-one remove is written without asking the membership write guard.
s{\n                if \(\!self::claim_membership_write\(\$rule, \(int\) \$user->userid\)\) \{\n                    return;\n                \}\n}{\n}s;
