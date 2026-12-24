# IK: "include missing data" leaves out a date left off.
s{return \' OR \' \. self\:\:cast_date\(\"\$tablealias\.\$fieldname\"\) \. \' \= 0\'\;}{return '';}s;
