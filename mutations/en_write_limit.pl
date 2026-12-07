# EN: the per-user write limit is dropped: every write is allowed.
s{\n        if \(\$count >= self::LIMIT\) \{\n            return false;\n        \}\n}{\n}s;
