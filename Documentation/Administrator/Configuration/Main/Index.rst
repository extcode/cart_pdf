.. include:: ../../../Includes.rst.txt

==================
Main Configuration
==================

Preparation: Site sets
----------------------

The documents are configured with site settings. Add the site sets of the
required document types to the site, see :ref:`installation`.

.. _site-settings:

Site settings
-------------

The site set of each document type defines its settings below
``extcode.cartPdf.<type>``, the types are ``order``, ``invoice``,
``delivery`` and ``creditNote``. The template paths of all document types are
configured below ``extcode.cartPdf.view``. The
:file:`settings.definitions.yaml` of the site sets in
:file:`EXT:cart_pdf/Configuration/Sets/` list all settings with their type
and default.

A document is rendered with the settings of the site which contains the
storage page of the order.

Override a setting in the :file:`settings.yaml` of the site or of the site set
of a site package:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         header:
           margin: 35
         letterhead:
           html:
             date:
               positionY: 90

Numbers are configured without unit, lengths and positions in mm. A value of
the wrong type, e.g. ``30mm`` for a number, is ignored and the default is
used.

The settings are not meant to be edited in the site settings editor of the
backend: the layout of a document consists of many settings which depend on
each other.

Own parts
~~~~~~~~~

Add an own part to the letterhead, the header, the footer or the body
(``body.before`` and ``body.after``) with its settings:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         letterhead:
           html:
             customerNumber:
               width: 60
               height: 5
               positionX: 130
               positionY: 90
               align: R

The part is rendered with the template of its name, e.g.
:file:`InvoicePdf/Letterhead/CustomerNumber.html` in an own template path,
see :ref:`templates`. The parts of the header and the footer configure the
path of their template with ``templatePath``, e.g. ``/InvoicePdf/Header/``.

Settings without a definition are used as they are. A site package can define
the settings of its parts in the :file:`settings.definitions.yaml` of its site
set, then their values are checked like the ones of cart_pdf:

.. code-block:: yaml
   :caption: EXT:site_package/Configuration/Sets/SitePackage/settings.definitions.yaml

   settings:
     extcode.cartPdf.invoice.letterhead.html.customerNumber.positionX:
       label: 'Invoice: horizontal position of the customer number'
       type: number
       default: 130

Settings can not be removed. To remove a part of cart_pdf, override its
template with an empty one.

.. _templates:

Templates
~~~~~~~~~

Add an own template path with a higher key, its templates override the ones
of cart_pdf:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       view:
         templateRootPaths:
           10: 'EXT:site_package/Resources/Private/Templates/CartPdf/'
         partialRootPaths:
           10: 'EXT:site_package/Resources/Private/Partials/CartPdf/'

Preparation: Folder for PDF files
---------------------------------

Furthermore, the folders must be created in which the PDF files are to be
stored. The default settings expect the folders *tx_cart/order_pdf*,
*tx_cart/invoice_pdf*, *tx_cart/delivery_pdf* and *tx_cart/credit_note_pdf*
in the fileadmin directory. Other folders are configured for each document
type with ``storageRepository`` and ``storageFolder``.

.. WARNING::
   The file names of the documents are their numbers, e.g. ``RE-2026-0042.pdf``.
   If the folders can be accessed from the Internet, anyone with the link to
   one document can download the others. Protect them, see
   :ref:`protect-the-documents`.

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

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         storageRepository: 2
         storageFolder: invoice_pdf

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

Besides the parts and their positions, the following settings of a document
type change the layout of all its HTML parts:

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

   .. code-block:: yaml
      :caption: config/sites/<site>/settings.yaml

      extcode:
        cartPdf:
          invoice:
            stylesheets:
              20: 'EXT:site_package/Resources/Private/Css/Pdf.css'

   tc-lib-pdf supports a subset of CSS, e.g. element and class selectors,
   fonts, colors, borders and text alignment.

``body.order.summary.fields``
   The lines of the summary below the products of the order, invoice and
   delivery note, e.g. ``total.gross``. Before cart_pdf 11 they were copied
   from ``plugin.tx_cart.settings.showCartAction.summary`` of cart.
