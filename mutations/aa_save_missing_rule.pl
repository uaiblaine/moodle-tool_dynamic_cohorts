# AA: a missing rule id is reported instead of being decided in the system context.
s{rule_access::require_manage\(rule_access::context_for\(\$storedrule\)\);}{rule_access::require_manage((new rule((int) \$formdata->id))->get_context());}s;
