# HH: a bulk insert is written for a rule that changed meanwhile.
s{            foreach \(array_chunk\(\$userstoadd\, self\:\:BULK_PROCESSING_SIZE\) as \$chunk\) \{
                if \(\!self\:\:is_unchanged\(\$stored\)\) \{
                    return\;
                \}
}{            foreach (array_chunk(\$userstoadd, self::BULK_PROCESSING_SIZE) as \$chunk) \{
}s;
