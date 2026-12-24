# IU: enabling a broken rule says only "Invalid parameter value detected".
s{throw new \\moodle_exception\('cannotenablebrokenrule', 'tool_dynamic_cohorts'\);}{throw new invalid_parameter_exception('broken');}s;
