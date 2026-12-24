# IP: the upgrade releases every managed cohort.
s{\'component \= \? AND id NOT IN \(SELECT cohortid FROM \{tool_dynamic_cohorts\}\)\'}{'component = ?'}s;
