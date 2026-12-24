# IB: an enrolment that has not started counts.
s{\{\$uetable\}\.timestart \<\= \:\{\$timestartparam\}}{\{\$uetable\}.timestart <> :\{\$timestartparam\} + 1}s;
