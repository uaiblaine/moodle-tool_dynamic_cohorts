# IJ: a date left off is in the past.
s{            case self\:\:DATE_IN_THE_PAST\:
                \$where \= \"\(\$field \<\= \:\$param AND \$field \<\> 0\)\"\;}{            case self::DATE_IN_THE_PAST:
                \$where = "\$field <= :\$param";}s;
