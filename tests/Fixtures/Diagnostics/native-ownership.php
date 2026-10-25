<?php

if ($argv[1] === 'nonzero') {
    exit(3);
}
fwrite(STDERR, 'low-list-owned-unexpected-stderr');
