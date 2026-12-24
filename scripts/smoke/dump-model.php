<?php
require dirname( __DIR__, 2 ) . '/src/Catalog/Estimate.php';
echo json_encode( Oxysoft\OxyCatalog\Catalog\Estimate::model() );
