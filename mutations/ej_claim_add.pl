# EJ: a one-by-one add is written without asking the membership write guard.
s{\n                if \(\!self::claim_membership_write\(\$rule, \(int\) \$user->id\)\) \{\n                    return;\n                \}\n                cohort_add_member}{\n                cohort_add_member}s;
