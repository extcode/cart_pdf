.. include:: ../../Includes.rst.txt

.. _fonts:

=====
Fonts
=====

cart_pdf renders the documents with ``tecnickcom/tc-lib-pdf``. Neither
cart_pdf nor tc-lib-pdf ship fonts: the project generates the fonts of
``tecnickcom/tc-lib-pdf-font`` or provides its own fonts. Without fonts the
rendering of a document fails with an
``\Extcode\CartPdf\Exception\MissingFontException``.

The font is selected per document type with the site setting ``font``
(default ``helvetica``), e.g. ``extcode.cartPdf.invoice.font: times``, see
:ref:`site-settings`.

.. _fonts-bold-and-italic:

Bold and italic
===============

The templates write parts of a text bold or italic with HTML, e.g. ``<b>``,
``<strong>``, ``<i>`` or ``<em>``, or with CSS, e.g. ``font-weight: bold``
in an own stylesheet, see :ref:`layout-and-stylesheets`. The headings of
tables (``<th>``) are bold by default:

.. code-block:: html

   Please pay <b>within 14 days</b> to the <i>account below</i>.

Each style is a separate font file, e.g. ``helveticab.json`` for bold, which
is loaded only when it is used. Embedded fonts, e.g. own fonts or the fonts for
PDF/A, contain only the characters used in the document.

Generate the fonts of tc-lib-pdf-font
=====================================

Composer runs the scripts of the root ``composer.json`` only, so add the
generation of the fonts to the ``composer.json`` of the project:

.. code-block:: json
   :caption: composer.json

   {
       "scripts": {
           "tc-lib-pdf-fonts": [
               "@php vendor/tecnickcom/tc-lib-pdf-font/util/build_fonts.php"
           ],
           "post-install-cmd": [
               "@tc-lib-pdf-fonts"
           ],
           "post-update-cmd": [
               "@tc-lib-pdf-fonts"
           ]
       }
   }

Adjust the path, if the ``vendor-dir`` of the project differs. The script
downloads the font sources from GitHub and converts them into
:file:`vendor/tecnickcom/tc-lib-pdf-font/target/fonts/`, e.g. the core fonts
Helvetica, Times and Courier, the PDF/A fonts like ``pdfahelvetica`` and
DejaVu. Run it once manually with:

.. code-block:: bash

   php vendor/tecnickcom/tc-lib-pdf-font/util/build_fonts.php

If the fonts are generated in the build of a deployment, make sure the
directory is deployed with the ``vendor`` directory.

The fonts come with their licenses in the generated directories. Check them
before using a font in the documents.

Use own fonts
=============

Convert a TrueType or OpenType font into the format of tc-lib-pdf and store
the generated files in a directory of the project, e.g. in a site package:

.. code-block:: bash

   php vendor/tecnickcom/tc-lib-pdf-font/util/convert.php \
       --outpath=packages/site_package/Resources/Private/Fonts/ \
       --type=TrueTypeUnicode \
       --flags=32 \
       --encoding_id=10 \
       --fonts=MyFont-Regular.ttf

Each style of a font is a separate file. The name of the file is the font
name in lowercase followed by the style: ``myfont.json``, ``myfontb.json``
(bold), ``myfonti.json`` (italic) and ``myfontbi.json`` (bold italic). Keep
the generated ``.z`` and ``.ctg.z`` files next to the ``.json`` files.
A style without file in the ``fontPath`` is written with the regular font,
the :ref:`configuration-check` reports it as a warning.

Configure the directory and the font for the document type:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         font: myfont
         fontPath: 'EXT:site_package/Resources/Private/Fonts/'

cart_pdf loads a font from the ``fontPath`` first and falls back to the fonts
of tc-lib-pdf-font.

Images and other files
======================

tc-lib-pdf reads local files only from allowed directories and no remote
files. cart_pdf allows the project directory, the public directory, the
``fontPath`` and the directories of the files configured in the settings, e.g.
the logo. Images in templates have to be located in one of these
directories and are referenced by their absolute path.

Check the fonts
===============

The :ref:`configuration-check` shows whether the fonts of all document types
can be loaded.
