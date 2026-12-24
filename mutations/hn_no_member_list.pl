# HN: the removals are read as the whole member list.
s{WHERE \{\$members\}\.cohortid \= \:\{\$cohortparam\} \{\$onlyuser\}
                                           AND \{\$matches\}\.id IS NULL\"}{WHERE \{\$members\}.cohortid = :\{\$cohortparam\} \{\$onlyuser\}"}s;
