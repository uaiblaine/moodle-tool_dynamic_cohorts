# HJ: a refused bulk insert is replayed to the end for a rule that changed meanwhile.
s{if \(\$index \> 0 \&\& \$index \% self\:\:PROCESSING_SIZE \=\=\= 0 \&\& \!self\:\:is_unchanged\(\$stored\)\) \{}{if (false) \{}s;
