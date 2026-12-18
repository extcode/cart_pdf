.. include:: ../../../Includes.rst.txt

==================
Main Configuration
==================

Preparation: Include TypoScript
-------------------------------

The extension comes with several TypoScript configuration files. One for general configuration an one for each type of PDF.
They can be included via site sets or as static TypoScript, see :ref:`installation`.

Preparation: Folder for PDF files
---------------------------------

Furthermore, the folders must be created in which the PDF files are to be stored. The standard
TypoScript configuration sees folder *tx_cart/order_pdf*, *tx_cart/invoice_pdf*, *tx_cart/delivery_pdf* and *tx_cart/credit_note_pdf*
in the fileadmin directory. If another folder should be used, the values are available for each PDF data type
storageRepository and storageFolder ready.

.. WARNING::
   The file names of the documents are their numbers, e.g. ``RE-2026-0042.pdf``.
   If the folders can be accessed from the Internet, anyone with the link to
   one document can download the others. Protect them, see
   :ref:`protect-the-documents`.

.. NOTE::
   Please note that the configuration has to be done for both plugin.tx_cart and module.tx_cart,
   because the backend module uses the backend module configurations instead of the frontend at this point
   Plugin configurations.
   The change of the constants adapts to both configurations.

.. _protect-the-documents:

Protect the documents
---------------------

The documents contain personal data of the customers. By default they are
stored in fileadmin, which is a public storage: its files can be downloaded by
anyone who knows or guesses the URL, unless the web server denies the access.
The command ``cart_pdf:check-access`` of the :ref:`configuration-check`
reports documents which can be downloaded from outside. It is a hint for common
configurations, not a guarantee: e.g. other domains for the same directory are
not checked.

Recommended: a storage which is not public
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Create a file storage record with the list module on the root level (page 0)
with the driver "Local filesystem", a base path outside of the public
directory, e.g. :file:`/var/www/project/var/cart_pdf/` (path type "absolute",
the path has to be allowed in
``$GLOBALS['TYPO3_CONF_VARS']['BE']['lockRootPath']``), and without
"Is publicly available". Create the folders of the documents in it and
configure the storage for each document type:

.. code-block:: typoscript

   plugin.tx_cartpdf.invoicePdf {
       storageRepository = 2
       storageFolder = invoice_pdf
   }

TYPO3 delivers files of storages which are not public only via signed URLs,
the file name alone does not give access.

.. important::

   The base path has to be outside of the public directory. The web server
   delivers all files below the public directory, whether the storage is
   public in TYPO3 or not, e.g. a storage which is not public with the base
   path :file:`fileadmin/private/`.

Alternative: deny the access in the web server
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Deny the access to the folders of the documents in the configuration of the
web server, e.g. for the default folders:

.. code-block:: apache
   :caption: Apache, public/fileadmin/tx_cart/.htaccess

   Require all denied

.. code-block:: nginx
   :caption: nginx

   location ^~ /fileadmin/tx_cart/ {
       deny all;
   }

The command ``cart_pdf:check-access`` requests a probe file to find out
whether the web server denies the access.

.. _layout-and-stylesheets:

Layout and stylesheets
----------------------

Each document type is configured in ``plugin.tx_cartpdf.<type>Pdf``, e.g.
``plugin.tx_cartpdf.invoicePdf``. Besides the parts and their positions, the
following settings change the layout of all HTML parts:

``lineHeight``
   Line height as a factor of the font size, default ``1.25``.

``lineWidth``
   Width of lines without an own ``style.width``, e.g. of the lines in header
   and footer, in mm, default ``0.2``.

``cellPadding``
   Left and right padding of the HTML parts, in mm, default ``1``. Header and
   footer are written without padding.

``stylesheets``
   Stylesheets for all HTML parts, in the order of their keys. cart_pdf adds
   :file:`EXT:cart_pdf/Resources/Private/Css/Document.css` with the key
   ``10``. Add an own stylesheet with a higher key to override its rules:

   .. code-block:: typoscript

      plugin.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:site_package/Resources/Private/Css/Pdf.css

   tc-lib-pdf supports a subset of CSS, e.g. element and class selectors,
   fonts, colors, borders and text alignment.
