# GB: the cohort cap counts distinct ids, so one cohort repeated past the cap is stored.
s{\} else if \(count\(\$ids\) > self::MAX_COHORTS\) \{}{\} else if (count(array_unique(\$ids)) > self::MAX_COHORTS) \{}s;
