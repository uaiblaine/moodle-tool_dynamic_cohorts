# HG: a one-by-one remove goes on for a rule that changed meanwhile.
s{            foreach \(array_chunk\(\$userstodelete\, self\:\:PROCESSING_SIZE\) as \$chunk\) \{
                if \(\!self\:\:is_unchanged\(\$stored\)\) \{
                    return\;
                \}
}{            foreach (array_chunk(\$userstodelete, self::PROCESSING_SIZE) as \$chunk) \{
}s;
