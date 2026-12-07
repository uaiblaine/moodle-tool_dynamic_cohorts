# EZ: An "in the last" period has no upper bound.
s{return \$int !== null && \$int >= 1 && \$int <= self::MAX_PERIOD_VALUE;}{return \$int !== null && \$int >= 1;}s;
