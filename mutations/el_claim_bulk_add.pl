# EL: a bulk insert is written without asking the membership write guard.
s{                    if \(\!self\:\:claim_membership_write\(\$rule\, \$stored\, \$addeduserid\)\) \{
                        return\;
                    \}
                    \$record \= new}{                    \$record = new}s;
