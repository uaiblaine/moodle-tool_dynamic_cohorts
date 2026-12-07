# GL: the template cap counts distinct ids, so one template repeated past the cap is stored.
s{\} else if \(self::posted_count\(\$data\['templateids'\]\) > self::MAX_TEMPLATES\) \{}{\} else if (count(\$ids) > self::MAX_TEMPLATES) \{}s;
