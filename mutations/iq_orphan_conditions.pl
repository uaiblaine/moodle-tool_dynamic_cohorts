# IQ: the upgrade leaves the conditions of rules that are gone.
s{\'ruleid NOT IN \(SELECT id FROM \{tool_dynamic_cohorts\}\)\'}{'id < 0'}s;
