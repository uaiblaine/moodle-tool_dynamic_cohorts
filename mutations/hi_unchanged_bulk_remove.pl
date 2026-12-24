# HI: a bulk delete is written for a rule that changed meanwhile.
s{            foreach \(array_chunk\(\$userstodelete\, self\:\:BULK_PROCESSING_SIZE\) as \$userids\) \{
                if \(\!self\:\:is_unchanged\(\$stored\)\) \{
                    return\;
                \}
}{            foreach (array_chunk(\$userstodelete, self::BULK_PROCESSING_SIZE) as \$userids) \{
}s;
