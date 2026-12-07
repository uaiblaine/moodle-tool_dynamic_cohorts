# FF: Include children drops the descendant contexts.
s{\$innerwhere \.= " AND \(\$ratable\.contextid \$parentsql\n\s*OR \$ratable\.contextid IN \(SELECT \{\$ctxtable\}\.id\n\s*FROM \{context\} \{\$ctxtable\}\n\s*WHERE \{\$pathlike\}\)\)";}{\$innerwhere .= " AND (\$ratable.contextid \$parentsql)";}s;
