<?php

class ExportDRJson
{
    const ROOT_NODE = "declarationsRecolteProductionRecoltants";
    const APPORT_NODE = "declarationProduitsRecoltes";
    const SITE_NODE = "declarationVolumesObtenusParSite";

    public $PRODUITS_APPORTEUR_NODE = "apports";
    public $NUMERO_APPORTEUR = "numeroCVIApporteur";

    protected $dr;
    protected $raw;
    protected $xml;
    private $DRXml;
    private $cache_dr_produits = [];
    private $cache_xml_produits = [];

    public function __construct(DR $declaration)
    {
        $this->dr = $declaration;
        $this->DRXml = new ExportDRXml($declaration, null);
        $this->xml = $this->DRXml->getXml();

        $this->cache_dr_produits = $this->dr->getProduits();
        $this->cache_xml_produits = $this->getProduitsFromXML();
    }

    public function isValide()
    {
        return $this->dr->isValideeTiers();
    }

    public function export()
    {
        if(!count($this->raw[self::APPORT_NODE]['produitsRecoltes'])) {
            return null;
        }
        $json = json_encode($this->raw);

        if (json_last_error() !== JSON_ERROR_NONE) {
            echo json_last_error_msg();
            return false;
        }

        return $json.PHP_EOL;
    }

    public function build()
    {
        $root = $this->getRootInfos();
        $root[self::APPORT_NODE]['produitsRecoltes'] = array_values($this->cache_xml_produits);
        $sites = $this->getSites($root[self::APPORT_NODE]['produitsRecoltes']);
        if(count($sites)) {
            $root[self::SITE_NODE]['sites'] = $sites;
        }
        $this->raw = $root;
    }

    public function getRootInfos()
    {
        $infos = [
            'campagne' => $this->dr->campagne.'-'.($this->dr->campagne + 1),
            'numeroCVIRecoltant' => $this->dr->declarant->cvi,
            'dateDepot' => DateTimeImmutable::createFromFormat('Y-m-d', $this->dr->validee)
                                            ->format('d/m/Y 00:00:00'),
            self::APPORT_NODE => ['produitsRecoltes' => []],
            //self::SITE_NODE => ['sites' => []]
        ];

        // Même codes que pour la SV : ER, RV, AU
        // N'existe pas dans le schéma de la DR
        if ($this->dr->exist('motif_modification') && $this->dr->motif_modification) {
            $motif = ['code' => $this->dr->motif_modification->motif];

            if ($motif['code'] === SV::SV_MOTIF_MODIFICATION_AUTRE) {
                $motif['libelleAutre'] = $this->dr->motif_modification->libelle;
            }

            $infos['motifModification'] = $motif;
        }

        return $infos;
    }

    /**
     * Transforme les informations XML en tableau de produit
     *
     * @return array <string, array> Code douane en clé, informations produit en valeur
     */
    public function getProduitsFromXML()
    {
        $produits = [];

        $correspondanceNumLigneJson = [
            "L5" => "recolteTotale",
            "L9" => "conserveCaveParticuliereExploitant",
            "L10" => "volEnVinification",
            "L12" => "volNonVinifie",
            "L13" => "VolMcMcrObtenu",
            //"L15" => "volMoutApteAOP",
            "L15" => "volVinRevendicableOuCommercialisable",
            "L16" => "volDRAOuLiesSoutirees",
            "L17" => "volEauEliminee",
            "L18" => "VSI",
            "L19" => "VCI",
        ];

        foreach($this->xml as $xmlCol) {
            $produit = [];
            $produit["typeRecoltant"] = "EX"; // Y a t'il des bailleurs vinificateurs ? (code BV)
            $produit["codeProduit"] = $xmlCol["L1"];
            $produit["zoneRecolte"] = $xmlCol["L3"];
            $produit["mentionValorisante"] = isset($xmlCol["mentionVal"]) ? $xmlCol["mentionVal"] : "";
            $produit["superficieRecolte"] = number_format(round($xmlCol["L4"] / 100, 4), 4, ".", "");
            if(isset($xmlCol['motifSurfZero']) && $xmlCol['motifSurfZero']) {
                $produit['motifAbsenceRecolte'] = ['codeAbsenceRecolte' => in_array($xmlCol['motifSurfZero'], ['PC', 'PS', 'IN', 'OG', 'AU']) ? $xmlCol['motifSurfZero'] : 'AU'];
                if ($produit['motifAbsenceRecolte']['codeAbsenceRecolte'] == 'AU') {
                    $produit['motifAbsenceRecolte']['motifAutreAbsenceRecolte'] = $xmlCol['motifSurfZero'];
                }
                $produit['recolteTotale'] = number_format(0, 2, ".", "");
                $produits[] = $produit;
                continue;
            }
            foreach($correspondanceNumLigneJson as $xmlKey => $jsonKey) {
                if(round(floatval($xmlCol["exploitant"][$xmlKey]), 2) > 0) {
                    $produit[$jsonKey] = number_format(round($xmlCol["exploitant"][$xmlKey], 2), 2, ".", "");
                }
            }
            foreach($xmlCol["exploitant"] as $xmlLigneKey => $xmlLigneValue) {
                if(preg_match("/^L6_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvDestinataire" => $xmlLigneValue["numCvi"]."",
                        "volObtenuIssuRaisins" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    if(isset($xmlLigneValue["numTva"]) && $xmlLigneValue["numTva"]) {
                        unset($vente["numeroEvvDestinataire"]);
                        $vente['destinataireTVA'] = ['numeroDestinataireTVA' => $xmlLigneValue["numTva"]];
                    }
                    $produit["destinationVentesRaisins"][] = $vente;
                }
                if(preg_match("/^L7_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvDestinataire" => $xmlLigneValue["numCvi"]."",
                        "volObtenuIssuMouts" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    if(isset($xmlLigneValue["numTva"]) && $xmlLigneValue["numTva"]) {
                        unset($vente["numeroEvvDestinataire"]);
                        $vente['destinataireTVA'] = ['numeroDestinataireTVA' => $xmlLigneValue["numTva"]];
                    }
                    $produit["destinationVentesMouts"][] = $vente;
                }
                if(preg_match("/^L8_/", $xmlLigneKey)) {
                    $vente = [
                        "numeroEvvCaveCoop" => $xmlLigneValue["numCvi"]."",
                        "volObtenuApportRaisins" => number_format(round($xmlLigneValue["volume"], 2), 2, ".", ""),
                    ];
                    $produit["destinationApportsCaveCoop"][] = $vente;
                }
            }

            if (
                isset($xmlCol['colonneAss'])
                && isset($produit["conserveCaveParticuliereExploitant"])
                && $xmlCol['colonneAss']['exploitant']['L5'] > 0
            ) {
                $produitAssocie = [
                    "typeAssociation" => "REB",
                    "codeProduitAssocie" => $xmlCol['colonneAss']['L1'],
                    "recolteTotaleProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L5'], 2), 2, ".", ""),
                    "conserveCavePartExploitProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L9'], 2), 2, ".", ""),
                    "volEnVinificationProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L10'], 2), 2, ".", ""),
                    "volVinRevendicOuCommerciaProdAssocie" => number_format(round($xmlCol['colonneAss']['exploitant']['L14'], 2), 2, ".", ""),
                ];

                /*foreach($xmlCol['colonneAss']["exploitant"] as $xmlColAssLigneKey => $xmlColAssLigneValue) {
                    if(preg_match("/^L8_/", $xmlColAssLigneKey)) {
                        $vente = [
                            "numeroEvvCaveCoop" => $xmlColAssLigneValue["numCvi"]."",
                            "volObtenuApportRaisins" => number_format($xmlColAssLigneValue["volume"], 2, ".", ""),
                        ];
                        $produitAssocie["destinationApportsCaveCoopProdAssocie"][] = $vente;
                    }
                    }*/

                $produit["produitsAssocies"][] = $produitAssocie;
            }

            $produits[$produit["codeProduit"]] = $produit;
        }

        if(array_key_exists("1S001M", $produits) && array_key_exists("produitsAssocies", $produits["1B001MST"])) {
            $ratio = $produits["1S001M"]["conserveCaveParticuliereExploitant"] / $produits["1B001MST"]["conserveCaveParticuliereExploitant"];
            $produits["1S001M"]["produitsAssocies"] = $produits["1B001MST"]["produitsAssocies"];
            $produits["1S001M"]["produitsAssocies"][0]["codeProduitAssocie"] = "4S999B";
            foreach($produits["1S001M"]["produitsAssocies"][0] as $key => $value) {
                if(!is_numeric($value)) {
                    continue;
                }
                $produits["1S001M"]["produitsAssocies"][0][$key] = round($produits["1S001M"]["produitsAssocies"][0][$key] * $ratio, 2);
                $produits["1B001MST"]["produitsAssocies"][0][$key] -= $produits["1S001M"]["produitsAssocies"][0][$key];
                $produits["1S001M"]["produitsAssocies"][0][$key] = number_format($produits["1S001M"]["produitsAssocies"][0][$key], 2, ".", "");
                $produits["1B001MST"]["produitsAssocies"][0][$key] = number_format($produits["1B001MST"]["produitsAssocies"][0][$key], 2, ".", "");
            }
        }
        if(array_key_exists("1B001M", $produits) && array_key_exists("produitsAssocies", $produits["1B001MST"])) {
            $produits["1B001M"]["produitsAssocies"] = $produits["1B001MST"]["produitsAssocies"];
        }

        unset($produits["1B001MST"]);

        return $produits;
    }

    protected function getSites($produits)
    {
        if (count($this->dr->stockage->toArray()) < 2) {
            return $this->getSitesPre2026($produits);
        }

        return $this->getSitesPre2026($produits);

        $sites = [];
        foreach ($this->dr->stockage as $stockage) {
            $site = [];
            $site['codeSite'] = $stockage->numero;
            $site['produits'] = [];
            $sites[$stockage->numero] = $site;
        }

        $recapProduitsStockage = $this->dr->getRecapProduitsStockage();

        if (empty($recapProduitsStockage)) {
            return [];
        }

        $hash2douane = [];
        // méchanique pour retrouver le code douane lié à la hash
        // le récap n'a pas le code douane, et le xml n'a pas la hash
        foreach ($this->cache_dr_produits as $hash_dr => $produit_dr) {
            $code_douane = $this->processCodeDouane($produit_dr['codeDouane']);

            if (array_key_exists($code_douane, $this->cache_xml_produits) === false) {
                $code_douane = $code_douane." ";

                if (array_key_exists($code_douane, $this->cache_xml_produits) === false) {
                    continue;
                }
            }

            $hash2douane[$hash_dr][] = $code_douane;
        }

        $hash2douane_has_multiple = count(array_filter($hash2douane, function ($v) {
            return count($v) > 1;
        })) > 0;

        if ($hash2douane_has_multiple) {
            // ne devrait pas arriver
            throw new Exception ("Plusieurs codes douanes pour une hash");
        }

        foreach ($recapProduitsStockage as $hash => $produit) {
            if (strpos($hash, '/cepage_RB') !== false) {
                continue; // pas les rebêches dans les sites
            }

            if (strpos($hash, '/appellation_CREMANT') !== false) {
                continue; // pas les crémants dans la boucle, plus tard pour le ratio
            }

            $has_volume = $produit->volume_revendique;

            if (! $has_volume) {
                continue;
            }

            $code_produit = null;
            // obligé de faire un foreach car certaines hashs s'arretent à la mention
            foreach ($hash2douane as $h => $cd) {
                if (strpos($h, $hash) === 0) {
                    $code_produit = current($cd);
                }
            }

            $mention = $produit->denominationComplementaire;

            foreach ($this->dr->stockage as $id => $lieu) {
                $produitsLieu = $lieu->produits;
                $produitsLieu = (is_array($produitsLieu) === false) ? $produitsLieu->toArray() : $produitsLieu;

                $volume = (array_key_exists($hash, $produitsLieu)) ? number_format($produitsLieu[$hash], 2, ".", "") : "0.00";

                $add = [
                    'codeProduit' => $code_produit,
                    'mentionValorisante' => $mention ?: "",
                    'volumeObtenu' => $volume
                ];

                $sites[$lieu->numero]['produits'][] = $add;
            }
        }

        // On gère le ratio du crémant blanc / rosé
        if (array_key_exists("/recolte/certification/genre/appellation_CREMANT/mention", $recapProduitsStockage) === true) {
            $nb_sites = count($sites);
            $has_cremant_blanc = array_key_exists("1B001M", $this->cache_xml_produits);
            $has_cremant_rose  = array_key_exists("1S001M", $this->cache_xml_produits);

            if ($has_cremant_blanc) {
                $volume = number_format(
                    $this->cache_xml_produits['1B001M']['volVinRevendicableOuCommercialisable'] / $nb_sites
                , 2, ".", "");
                $add = [
                    'codeProduit' => '1B001M',
                    'mentionValorisante' => '',
                    'volumeObtenu' => $volume,
                ];

                foreach ($sites as &$s) {
                    $s['produits'][] = $add;
                }
            }

            if ($has_cremant_rose) {
                $volume = number_format(
                    $this->cache_xml_produits['1S001M']['volVinRevendicableOuCommercialisable'] / $nb_sites
                , 2, ".", "");
                $add = [
                    'codeProduit' => '1S001M',
                    'mentionValorisante' => '',
                    'volumeObtenu' => $volume,
                ];

                foreach ($sites as &$s) {
                    $s['produits'][] = $add;
                }
            }
        }

        return array_values($sites);
    }

    protected function getSitesPre2026($produits)
    {
        $etablissement = $this->dr->getEtablissementObject();
        if(count($etablissement->getLieuxStockage()) < 2) {

            return [];
        }

        $douane2hash = $this->douane2hash();
        $recapProduitsStockage = $this->dr->getRecapProduitsStockage();

        $lieuPrincipal = $etablissement->getLieuStockagePrincipal();

        $sites = [];
        foreach ($this->dr->stockage as $stockage) {
            $site = [];
            $site['codeSite'] = $stockage->numero;
            $site['produits'] = [];

            foreach ($produits as $produit) {
                if (
                    !isset($produit['volVinRevendicableOuCommercialisable'])
                    || !floatval($produit['volVinRevendicableOuCommercialisable'])
                ) {
                    continue;
                }

                if (in_array($produit['codeProduit'], ['1B001M', '1S001M'])) {
                    continue; // pas les crémants dans la boucle, plus tard pour le ratio
                }

                if (array_key_exists($produit['codeProduit'], $douane2hash) === false) {
                    continue;
                }

                $key_produit = $produit['codeProduit'].$produit['mentionValorisante'];

                if(!isset($site['produits'][$key_produit])) {
                    $site['produits'][$key_produit] = [
                        'codeProduit' => $produit['codeProduit'],
                        'mentionValorisante' => $produit['mentionValorisante'],
                        'volumeObtenu' => "0.00",
                    ];
                }

                foreach ($stockage->getProduits() as $hash_stockage => $volume_stockage) {
                    if (strpos(
                        current($douane2hash[$produit['codeProduit']]),
                        $hash_stockage
                    ) !== false) {
                        $site['produits'][$key_produit]['volumeObtenu'] = number_format(
                            $site['produits'][$key_produit]['volumeObtenu'] + $volume_stockage,
                            2, ".", ""
                        );
                    }
                }
            }

            if (array_key_exists("/recolte/certification/genre/appellation_CREMANT/mention", $recapProduitsStockage) === true) {
                $volume_cremant_total = $recapProduitsStockage["/recolte/certification/genre/appellation_CREMANT/mention"]->volume_revendique;
                $has_cremant_blanc = array_key_exists("1B001M", $this->cache_xml_produits);
                $has_cremant_rose  = array_key_exists("1S001M", $this->cache_xml_produits);

                if ($stockage->isPrincipale()) {
                    $stockage_produits = (array) $stockage->getProduits();
                } elseif ($stockage->exist('produits')) {
                    $stockage_produits = $stockage->_get('produits')->toArray(true, false);
                } else {
                    $stockage_produits = [];
                }

                // On gère le ratio du crémant blanc / rosé
                if (array_key_exists("/recolte/certification/genre/appellation_CREMANT/mention", $stockage_produits) === true) {
                    if ($has_cremant_blanc) {
                        $volume_stockage = $stockage_produits['/recolte/certification/genre/appellation_CREMANT/mention'];
                        $volume_total_blanc = $this->cache_xml_produits['1B001M']['volVinRevendicableOuCommercialisable'];
                        $ratio = $volume_total_blanc * 100 / $volume_cremant_total;

                        $volume = number_format(
                            $volume_stockage * $ratio / 100
                        , 2, ".", "");
                        $add = [
                            'codeProduit' => '1B001M',
                            'mentionValorisante' => '',
                            'volumeObtenu' => $volume,
                        ];

                        $site['produits']['1B001M'] = $add;
                    }

                    if ($has_cremant_rose) {
                        $volume_stockage = $stockage_produits['/recolte/certification/genre/appellation_CREMANT/mention'];
                        $volume_total_rose = $this->cache_xml_produits['1S001M']['volVinRevendicableOuCommercialisable'];
                        $ratio = $volume_total_rose * 100 / $volume_cremant_total;

                        $volume = number_format(
                            $volume_stockage * $ratio / 100
                        , 2, ".", "");
                        $add = [
                            'codeProduit' => '1S001M',
                            'mentionValorisante' => '',
                            'volumeObtenu' => $volume,
                        ];

                        $site['produits']['1S001M'] = $add;
                    }
                } else {
                    $site['produits']['1B001M'] = [
                        'codeProduit' => '1B001M',
                        'mentionValorisante' => '',
                        'volumeObtenu' => "0.00",
                    ];
                    $site['produits']['1S001M'] = [
                        'codeProduit' => '1S001M',
                        'mentionValorisante' => '',
                        'volumeObtenu' => "0.00",
                    ];
                }
            }

            $site['produits'] = array_values($site['produits']);
            $sites[] = $site;
        }

        return $sites;

        $site['produits'] = array_values($site['produits']);
        foreach($site['produits'] as $key => $produit) {
            $site['produits'][$key]['volumeObtenu'] = number_format($produit['volumeObtenu'], 2, ".", "");
        }

        if(!count($site['produits'])) {
            return [];
        }

        $sites = [$site];

        foreach($etablissement->getLieuxStockage() as $lieuStockage) {
            if($lieuStockage->numero != $site['codeSite']) {
                $addSite = ['codeSite' => $lieuStockage->numero, 'produits' => []];
                foreach($site['produits'] as $produit) {
                    $produit['volumeObtenu'] = number_format(0, 2, ".", "");
                    $addSite['produits'][] = $produit;
                }
                $sites[] = $addSite;
            }
        }

        return $sites;
    }

    private function douane2hash()
    {
        $douane2hash = [];
        // mécanique pour retrouver le code douane lié à la hash
        // le récap n'a pas le code douane, et le xml n'a pas la hash
        foreach ($this->cache_dr_produits as $hash_dr => $produit_dr) {
            $code_douane = $this->processCodeDouane($produit_dr['codeDouane']);

            if (array_key_exists($code_douane, $this->cache_xml_produits) === false) {
                $code_douane = $code_douane." ";

                if (array_key_exists($code_douane, $this->cache_xml_produits) === false) {
                    continue;
                }
            }

            $douane2hash[$code_douane][] = $hash_dr;
        }

        return $douane2hash;
    }

    private function processCodeDouane($code)
    {
        $code = (strpos($code, ',') === false) ? $code : strstr($code, ',', true);

        if (strpos($code, "1B001M") === 0) {
            return "1B001M";
        }

        if (strpos($code, "1S001M") === 0) {
            return "1S001M";
        }

        if (strpos($code, "1S001S") === 0) {
            return "1S001S ";
        }

        if (strpos($code, "1R001S") === 0) {
            return "1R001S ";
        }

        $code = str_replace(['D1', 'D2'], ['D6', 'D7'], $code);

        return $code;
    }

    public function addHeaders($response)
    {
        $response->setHttpHeader('Content-Type', 'application/json');
        $response->setHttpHeader('Content-Disposition', 'attachment; filename="' . $this->dr->_id . '_douane.json"');
        $response->setHttpHeader('Content-Transfer-Encoding', 'binary');
        $response->setHttpHeader('Pragma', '');
        $response->setHttpHeader('Cache-Control', 'public');
        $response->setHttpHeader('Expires', '0');
    }
}
