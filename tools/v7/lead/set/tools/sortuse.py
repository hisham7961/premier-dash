"""sortuse.py FILE — put the imports of a joined PHP file in order, the way pint wants them."""
import pathlib, subprocess, sys
p = pathlib.Path(sys.argv[1]).resolve()
backend = next(d for d in p.parents if (d / 'artisan').exists())
subprocess.run(['vendor/bin/pint', '--quiet', str(p)], cwd=backend, check=False)
