# EL: a bulk insert is written without asking the membership write guard.
s{\n                    // Claimed before the chunk is written; the replay below writes the same rows\.\n                    if \(\!self::claim_membership_write\(\$rule, \(int\) \$user->id\)\) \{\n                        return;\n                    \}\n}{\n}s;
