# FP: a TypeError from a condition escapes the matching-users report.
s#\} catch \(\\Throwable \$exception\) \{\n            \$sql = new condition_sql#} catch (\\Exception \$exception) {\n            \$sql = new condition_sql#s;
