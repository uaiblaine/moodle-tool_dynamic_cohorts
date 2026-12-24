# IH: a date left off is before any date.
s{            case self\:\:DATE_IS_BEFORE\:
                \$where \= \"\(\$field \<\= \:\$param AND \$field \<\> 0\)\"\;}{            case self::DATE_IS_BEFORE:
                \$where = "\$field <= :\$param";}s;
