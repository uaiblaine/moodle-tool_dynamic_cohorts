# EM: a bulk delete is written without asking the membership write guard.
s{                foreach \(\$userids as \$removeduserid\) \{
                    if \(\!self\:\:claim_membership_write\(\$rule\, \$stored\, \$removeduserid\)\) \{
                        return\;
                    \}
                \}
}{}s;
