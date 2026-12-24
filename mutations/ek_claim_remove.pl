# EK: a one-by-one remove is written without asking the membership write guard.
s{                    if \(\!self\:\:claim_membership_write\(\$rule\, \$stored\, \$removeduserid\)\) \{
                        return\;
                    \}
                    cohort_remove_member\(}{                    cohort_remove_member(}s;
