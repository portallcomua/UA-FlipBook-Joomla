<?php
namespace UAServer\Component\UAFlipBook\Site\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Database\DatabaseInterface;
use UAServer\Component\UAFlipBook\Administrator\Model\RemotePdf;

require_once JPATH_ADMINISTRATOR . '/components/com_uaflipbook/src/Model/RemotePdf.php';

class DisplayController extends BaseController
{
    protected $default_view = 'catalogs';

    /**
     * Zero-storage streaming proxy for remote HTTPS PDFs belonging to a published catalog.
     * Prevents open-proxy abuse by accepting only catalog ID + PDF index.
     */
    public function proxy(): void
    {
        $input = Factory::getApplication()->getInput();
        $id = max(0, $input->getInt('id', 0));
        $idx = max(0, $input->getInt('idx', 0));

        if ($id < 1) {
            http_response_code(404);
            exit('Catalog not found.');
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__uaflipbook_catalogs'))
            ->where($db->quoteName('id') . ' = ' . (int) $id);
        $db->setQuery($query);
        $catalog = $db->loadObject();

        if (!$catalog || (isset($catalog->published) && (int) $catalog->published !== 1)) {
            http_response_code(404);
            exit('Catalog not found.');
        }

        $files = json_decode((string) $catalog->files, true) ?: [];
        $coverFile = trim((string) ($catalog->cover_file ?? ''));
        $ordered = [];
        if ($coverFile !== '') {
            $ordered[$coverFile] = $coverFile;
        }
        foreach ($files as $f) {
            $f = trim((string) $f);
            if ($f !== '') {
                $ordered[$f] = $f;
            }
        }
        $list = array_values($ordered);
        $target = $list[$idx] ?? '';
        if ($target === '' || !RemotePdf::isRemoteUrl($target)) {
            http_response_code(404);
            exit('PDF not found.');
        }

        RemotePdf::stream($target, true);
    }
}
