# CC: no cap on the number of competencies.
s#self::posted_count\(\$data\['competencyids'\]\) > self::MAX_COMPETENCIES#false#s;
