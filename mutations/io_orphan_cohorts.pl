# IO: the upgrade leaves cohorts claimed by rules that are gone.
s{\'component \= \? AND id NOT IN \(SELECT cohortid FROM \{tool_dynamic_cohorts\}\)\'}{'component = ? AND id < 0'}s;
