# II: a date left off is after a date before 1970.
s{            case self\:\:DATE_IS_AFTER\:
                \$where \= \"\(\$field \>\= \:\$param AND \$field \<\> 0\)\"\;}{            case self::DATE_IS_AFTER:
                \$where = "\$field >= :\$param";}s;
