# FI: A category manager names a hidden course without viewhiddencourses.
s{return self::course_listed\(\(int\) \$DB->get_field\('course', 'visible', \['id' => \$courseid\]\), \$context\);}{return true;}s;
