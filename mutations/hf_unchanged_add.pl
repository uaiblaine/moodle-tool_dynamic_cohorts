# HF: a one-by-one add goes on for a rule that changed meanwhile.
s{            foreach \(array_chunk\(\$userstoadd\, self\:\:PROCESSING_SIZE\) as \$chunk\) \{
                if \(\!self\:\:is_unchanged\(\$stored\)\) \{
                    return\;
                \}
}{            foreach (array_chunk(\$userstoadd, self::PROCESSING_SIZE) as \$chunk) \{
}s;
