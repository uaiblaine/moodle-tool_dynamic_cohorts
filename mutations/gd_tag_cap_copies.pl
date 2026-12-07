# GD: the tag cap counts distinct ids, so one tag repeated past the cap is stored.
s{\} else if \(count\(\$ids\) > self::MAX_TAGS\) \{}{\} else if (count(array_unique(\$ids)) > self::MAX_TAGS) \{}s;
