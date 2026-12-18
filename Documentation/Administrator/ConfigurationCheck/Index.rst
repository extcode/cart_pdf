.. include:: ../../Includes.rst.txt

.. _configuration-check:

===================
Configuration check
===================

cart_pdf checks the documents of all sites with two checks. Both use the
TypoScript configuration of the backend module of the root page of each site,
as the documents are rendered in the backend with it. Document types without
configuration are left out.

Configuration
=============

.. code-block:: bash

   vendor/bin/typo3 cart_pdf:check

The check renders a page with the configuration of each document type and
checks:

*  whether the fonts of ``tecnickcom/tc-lib-pdf-font`` are generated, see
   :ref:`fonts`,
*  whether the configured ``font`` and ``fontStyle`` can be loaded and the
   ``fontPath`` exists,
*  whether the stylesheets and the files configured in TypoScript, e.g. the
   logo, exist,
*  whether the storage folder of the documents exists and the storage is
   writable.

It writes nothing and requests nothing, so it can run before a new release
goes live. Missing generated fonts are only a warning, as they are not needed
if all document types use fonts of their ``fontPath``.

Access to the documents
=======================

.. code-block:: bash

   vendor/bin/typo3 cart_pdf:check-access

The check stores a probe file in the folder of each document type, requests it
via the base URL of the site and deletes it again. It requests the public URL
of a public storage and, for a storage in the local file system, the path of
the file below the public directory, which the web server delivers whether
the storage is public or not.

*  Error: the probe file can be downloaded, protect the documents, see
   :ref:`protect-the-documents`.
*  Warning: the access could not be checked, e.g. as the server can not reach
   its own domain or the base of the site has no domain.
*  OK: the web server denies the access, or the folder is outside of the
   public directory in a storage which is not public.

.. attention::

   The check only requests the base URL of the site. Other domains or virtual
   hosts for the same directory, aliases, symbolic links or a CDN are not
   checked. The check is a hint for common configurations, not a guarantee.

Status report
=============

With ``typo3/cms-reports`` installed, the module
:guilabel:`System > Reports > Status Report` shows both checks in the sections
"Cart PDF: configuration" and "Cart PDF: access to the documents".

Deployment
==========

Both commands fail with an error and succeed with warnings, so they can be
used in a deployment:

*  ``cart_pdf:check`` in the new release before it goes live, e.g. to stop the
   deployment if the fonts have not been generated,
*  ``cart_pdf:check-access`` after the new release went live, as the probe file
   is requested via the domain of the site.

The commands need the database and the files of the installation, so they run
on the server, not in a build job without database.

Deployer
--------

.. code-block:: php
   :caption: deploy.php

   task('cart_pdf:check', function () {
       run('cd {{release_path}} && {{bin/php}} vendor/bin/typo3 cart_pdf:check');
   });

   task('cart_pdf:check-access', function () {
       run('cd {{current_path}} && {{bin/php}} vendor/bin/typo3 cart_pdf:check-access');
   });

   before('deploy:symlink', 'cart_pdf:check');
   after('deploy:symlink', 'cart_pdf:check-access');

GitHub Actions and Forgejo Actions
----------------------------------

Forgejo Actions use the same syntax, only the label of ``runs-on`` depends on
the runners of the instance. The SSH key is configured in a step before, e.g.
from a secret.

.. code-block:: yaml
   :caption: .github/workflows/deploy.yaml, .forgejo/workflows/deploy.yaml

   jobs:
     deploy:
       runs-on: ubuntu-latest
       steps:
         # ... build and upload the new release to releases/new

         - name: Check the configuration of the documents
           run: ssh deploy@shop.example.com 'cd /var/www/shop/releases/new && vendor/bin/typo3 cart_pdf:check'

         # ... switch the release live

         - name: Check the access to the documents
           run: ssh deploy@shop.example.com 'cd /var/www/shop/current && vendor/bin/typo3 cart_pdf:check-access'

To notice changes of the web server, run the access check regularly in an own
workflow with ``on: schedule``.

GitLab CI
---------

.. code-block:: yaml
   :caption: .gitlab-ci.yml

   stages:
     - deploy
     - verify

   deploy:
     stage: deploy
     script:
       # ... build and upload the new release to releases/new
       - ssh deploy@shop.example.com 'cd /var/www/shop/releases/new && vendor/bin/typo3 cart_pdf:check'
       # ... switch the release live

   check_access_to_documents:
     stage: verify
     script:
       - ssh deploy@shop.example.com 'cd /var/www/shop/current && vendor/bin/typo3 cart_pdf:check-access'

To notice changes of the web server, run the job regularly with a pipeline
schedule.

Scheduler
---------

Without a pipeline, the scheduler task "Execute console commands" runs
``cart_pdf:check-access`` regularly, a failed run is shown in the scheduler
module.
