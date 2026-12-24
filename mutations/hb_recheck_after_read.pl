# HB: what a condition names goes while its users are read, and the cohort is emptied.
s{if \(\(\$userstoadd \|\| \$userstodelete\) \&\& \$rule\-\>is_broken\(true\, \$conditions\)\) \{}{if (false) \{}s;
