# FU: rules_managed_in() keeps rules whose capability is prohibited in their context.
s{static fn\(rule \$rule\): bool => rule_access::can_manage\(rule_access::context_for\(\$rule\)\)}{static fn(rule \$rule): bool => true}s;
