# EJ: a one-by-one add is written without asking the membership write guard.
s{                    if \(\!self\:\:claim_membership_write\(\$rule\, \$stored\, \$addeduserid\)\) \{
                        return\;
                    \}
                    cohort_add_member\(\$cohortid\, \$addeduserid\)\;}{                    cohort_add_member(\$cohortid, \$addeduserid);}s;
