# IG: a stored date is read as nine digits, which a date past 2001 does not fit.
s{return \$DB\-\>get_dbfamily\(\) \=\=\= \'postgres\' \? \"CAST\(\{\$column\} AS BIGINT\)\" \: \$DB\-\>sql_cast_char2int\(\$column\, true\)\;}{return "CAST(\{\$column\} AS DECIMAL(9,0))";}s;
