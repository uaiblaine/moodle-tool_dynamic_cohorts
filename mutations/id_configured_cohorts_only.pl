# ID: checking the condition reads every cohort of the site.
s{count\(\$this\-\>get_configured_cohort_records\(\)\) \!\=\=}{count(array_intersect_key(\$this->get_all_cohorts(), array_flip(\$this->get_configured_cohorts()))) !==}s;
