# FK: The category's cohort list offers cohorts another component owns.
s{"SELECT c\.\* FROM \{cohort\} c WHERE \{\$sql\} AND \{\$ownersql\} ORDER BY c\.name, c\.idnumber"}{"SELECT c.* FROM {cohort} c WHERE {\$sql} ORDER BY c.name, c.idnumber"}s;
