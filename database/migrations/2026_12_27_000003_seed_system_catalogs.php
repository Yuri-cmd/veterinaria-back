<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Datos base de los catálogos del sistema (R15). Van en migración para que existan en toda instalación. Las razas
 * son una lista inicial de las más frecuentes: la dirección médica la valida y cada clínica puede agregar las suyas.
 * Cada fila: [código, nombre, código padre, atributos].
 */
return new class extends Migration
{
    private const DATA = <<<'JSON'
{
 "species": [
  [
   "dog",
   "Perro",
   null,
   {
    "scientific_name": "Canis lupus familiaris"
   }
  ],
  [
   "cat",
   "Gato",
   null,
   {
    "scientific_name": "Felis catus"
   }
  ],
  [
   "rabbit",
   "Conejo",
   null,
   {
    "scientific_name": "Oryctolagus cuniculus"
   }
  ],
  [
   "guinea_pig",
   "Cobayo (cuy)",
   null,
   {
    "scientific_name": "Cavia porcellus"
   }
  ],
  [
   "hamster",
   "Hámster",
   null,
   {
    "scientific_name": "Cricetinae"
   }
  ],
  [
   "ferret",
   "Hurón",
   null,
   {
    "scientific_name": "Mustela putorius furo"
   }
  ],
  [
   "bird",
   "Ave",
   null,
   null
  ],
  [
   "reptile",
   "Reptil",
   null,
   null
  ],
  [
   "other",
   "Otra especie",
   null,
   null
  ]
 ],
 "breed": [
  [
   "dog_mestizo",
   "Mestizo",
   "dog",
   null
  ],
  [
   "dog_labrador_retriever",
   "Labrador retriever",
   "dog",
   null
  ],
  [
   "dog_golden_retriever",
   "Golden retriever",
   "dog",
   null
  ],
  [
   "dog_pastor_aleman",
   "Pastor alemán",
   "dog",
   null
  ],
  [
   "dog_bulldog_frances",
   "Bulldog francés",
   "dog",
   null
  ],
  [
   "dog_bulldog_ingles",
   "Bulldog inglés",
   "dog",
   null
  ],
  [
   "dog_caniche",
   "Caniche (poodle)",
   "dog",
   null
  ],
  [
   "dog_chihuahua",
   "Chihuahua",
   "dog",
   null
  ],
  [
   "dog_yorkshire_terrier",
   "Yorkshire terrier",
   "dog",
   null
  ],
  [
   "dog_shih_tzu",
   "Shih tzu",
   "dog",
   null
  ],
  [
   "dog_schnauzer_miniatura",
   "Schnauzer miniatura",
   "dog",
   null
  ],
  [
   "dog_beagle",
   "Beagle",
   "dog",
   null
  ],
  [
   "dog_boxer",
   "Bóxer",
   "dog",
   null
  ],
  [
   "dog_rottweiler",
   "Rottweiler",
   "dog",
   null
  ],
  [
   "dog_american_pit_bull_terrier",
   "American pit bull terrier",
   "dog",
   null
  ],
  [
   "dog_husky_siberiano",
   "Husky siberiano",
   "dog",
   null
  ],
  [
   "dog_teckel",
   "Teckel (dachshund)",
   "dog",
   null
  ],
  [
   "dog_carlino",
   "Carlino (pug)",
   "dog",
   null
  ],
  [
   "dog_cocker_spaniel_ingles",
   "Cocker spaniel inglés",
   "dog",
   null
  ],
  [
   "dog_border_collie",
   "Border collie",
   "dog",
   null
  ],
  [
   "dog_maltes",
   "Maltés",
   "dog",
   null
  ],
  [
   "dog_pomerania",
   "Pomerania",
   "dog",
   null
  ],
  [
   "dog_perro_sin_pelo_del_peru",
   "Perro sin pelo del Perú",
   "dog",
   null
  ],
  [
   "dog_doberman",
   "Dóberman",
   "dog",
   null
  ],
  [
   "dog_gran_danes",
   "Gran danés",
   "dog",
   null
  ],
  [
   "dog_san_bernardo",
   "San Bernardo",
   "dog",
   null
  ],
  [
   "dog_bichon_frise",
   "Bichón frisé",
   "dog",
   null
  ],
  [
   "dog_jack_russell_terrier",
   "Jack Russell terrier",
   "dog",
   null
  ],
  [
   "dog_pastor_belga_malinois",
   "Pastor belga malinois",
   "dog",
   null
  ],
  [
   "dog_shar_pei",
   "Shar pei",
   "dog",
   null
  ],
  [
   "dog_akita",
   "Akita",
   "dog",
   null
  ],
  [
   "cat_mestizo",
   "Mestizo",
   "cat",
   null
  ],
  [
   "cat_domestico_de_pelo_largo",
   "Doméstico de pelo largo",
   "cat",
   null
  ],
  [
   "cat_persa",
   "Persa",
   "cat",
   null
  ],
  [
   "cat_siames",
   "Siamés",
   "cat",
   null
  ],
  [
   "cat_maine_coon",
   "Maine coon",
   "cat",
   null
  ],
  [
   "cat_angora_turco",
   "Angora turco",
   "cat",
   null
  ],
  [
   "cat_bengali",
   "Bengalí",
   "cat",
   null
  ],
  [
   "cat_britanico_de_pelo_corto",
   "Británico de pelo corto",
   "cat",
   null
  ],
  [
   "cat_ragdoll",
   "Ragdoll",
   "cat",
   null
  ],
  [
   "cat_esfinge",
   "Esfinge (sphynx)",
   "cat",
   null
  ],
  [
   "cat_azul_ruso",
   "Azul ruso",
   "cat",
   null
  ],
  [
   "cat_exotico_de_pelo_corto",
   "Exótico de pelo corto",
   "cat",
   null
  ],
  [
   "rabbit_mestizo",
   "Mestizo",
   "rabbit",
   null
  ],
  [
   "rabbit_belier",
   "Belier",
   "rabbit",
   null
  ],
  [
   "rabbit_cabeza_de_leon",
   "Cabeza de león",
   "rabbit",
   null
  ],
  [
   "rabbit_rex",
   "Rex",
   "rabbit",
   null
  ],
  [
   "rabbit_holandes_enano",
   "Holandés enano",
   "rabbit",
   null
  ]
 ],
 "document_type": [
  [
   "dni",
   "DNI",
   null,
   {
    "sunat_code": "1",
    "pattern": "^\\d{8}$"
   }
  ],
  [
   "ce",
   "Carné de extranjería",
   null,
   {
    "sunat_code": "4",
    "pattern": "^[A-Za-z0-9]{8,12}$"
   }
  ],
  [
   "ruc",
   "RUC",
   null,
   {
    "sunat_code": "6",
    "pattern": "^(10|15|16|17|20)\\d{9}$"
   }
  ],
  [
   "passport",
   "Pasaporte",
   null,
   {
    "sunat_code": "7",
    "pattern": "^[A-Za-z0-9]{6,12}$"
   }
  ],
  [
   "other",
   "Otro documento",
   null,
   {
    "sunat_code": "0",
    "pattern": null
   }
  ]
 ],
 "unit": [
  [
   "mcg",
   "Microgramo",
   null,
   {
    "symbol": "mcg",
    "dimension": "mass",
    "factor": 0.001
   }
  ],
  [
   "mg",
   "Miligramo",
   null,
   {
    "symbol": "mg",
    "dimension": "mass",
    "factor": 1
   }
  ],
  [
   "g",
   "Gramo",
   null,
   {
    "symbol": "g",
    "dimension": "mass",
    "factor": 1000
   }
  ],
  [
   "kg",
   "Kilogramo",
   null,
   {
    "symbol": "kg",
    "dimension": "mass",
    "factor": 1000000
   }
  ],
  [
   "ml",
   "Mililitro",
   null,
   {
    "symbol": "mL",
    "dimension": "volume",
    "factor": 1
   }
  ],
  [
   "l",
   "Litro",
   null,
   {
    "symbol": "L",
    "dimension": "volume",
    "factor": 1000
   }
  ],
  [
   "iu",
   "Unidad internacional",
   null,
   {
    "symbol": "UI",
    "dimension": "activity",
    "factor": 1
   }
  ],
  [
   "mcg_kg",
   "Microgramo por kilo",
   null,
   {
    "symbol": "mcg/kg",
    "dimension": "dose_mass",
    "factor": 0.001
   }
  ],
  [
   "mg_kg",
   "Miligramo por kilo",
   null,
   {
    "symbol": "mg/kg",
    "dimension": "dose_mass",
    "factor": 1
   }
  ],
  [
   "g_kg",
   "Gramo por kilo",
   null,
   {
    "symbol": "g/kg",
    "dimension": "dose_mass",
    "factor": 1000
   }
  ],
  [
   "ml_kg",
   "Mililitro por kilo",
   null,
   {
    "symbol": "mL/kg",
    "dimension": "dose_volume",
    "factor": 1
   }
  ],
  [
   "iu_kg",
   "UI por kilo",
   null,
   {
    "symbol": "UI/kg",
    "dimension": "dose_activity",
    "factor": 1
   }
  ],
  [
   "mcg_ml",
   "Microgramo por mililitro",
   null,
   {
    "symbol": "mcg/mL",
    "dimension": "concentration",
    "factor": 0.001
   }
  ],
  [
   "mg_ml",
   "Miligramo por mililitro",
   null,
   {
    "symbol": "mg/mL",
    "dimension": "concentration",
    "factor": 1
   }
  ],
  [
   "percent",
   "Porcentaje (p/v)",
   null,
   {
    "symbol": "%",
    "dimension": "concentration",
    "factor": 10
   }
  ],
  [
   "tablet",
   "Comprimido",
   null,
   {
    "symbol": "comp.",
    "dimension": "count",
    "factor": 1
   }
  ],
  [
   "capsule",
   "Cápsula",
   null,
   {
    "symbol": "cáps.",
    "dimension": "count",
    "factor": 1
   }
  ],
  [
   "drop",
   "Gota",
   null,
   {
    "symbol": "gota",
    "dimension": "drops",
    "factor": 1
   }
  ],
  [
   "puff",
   "Inhalación (puff)",
   null,
   {
    "symbol": "puff",
    "dimension": "puffs",
    "factor": 1
   }
  ],
  [
   "ampoule",
   "Ampolla",
   null,
   {
    "symbol": "amp.",
    "dimension": "ampoules",
    "factor": 1
   }
  ]
 ],
 "administration_route": [
  [
   "oral",
   "Oral",
   null,
   {
    "abbreviation": "VO"
   }
  ],
  [
   "iv",
   "Intravenosa",
   null,
   {
    "abbreviation": "IV"
   }
  ],
  [
   "im",
   "Intramuscular",
   null,
   {
    "abbreviation": "IM"
   }
  ],
  [
   "sc",
   "Subcutánea",
   null,
   {
    "abbreviation": "SC"
   }
  ],
  [
   "id",
   "Intradérmica",
   null,
   {
    "abbreviation": "ID"
   }
  ],
  [
   "io",
   "Intraósea",
   null,
   {
    "abbreviation": "IO"
   }
  ],
  [
   "topical",
   "Tópica",
   null,
   {
    "abbreviation": "TOP"
   }
  ],
  [
   "ophthalmic",
   "Oftálmica",
   null,
   {
    "abbreviation": "OFT"
   }
  ],
  [
   "otic",
   "Ótica",
   null,
   {
    "abbreviation": "OT"
   }
  ],
  [
   "intranasal",
   "Intranasal",
   null,
   {
    "abbreviation": "IN"
   }
  ],
  [
   "inhalation",
   "Inhalatoria",
   null,
   {
    "abbreviation": "INH"
   }
  ],
  [
   "rectal",
   "Rectal",
   null,
   {
    "abbreviation": "VR"
   }
  ],
  [
   "transdermal",
   "Transdérmica",
   null,
   {
    "abbreviation": "TD"
   }
  ],
  [
   "intraarticular",
   "Intraarticular",
   null,
   {
    "abbreviation": "IA"
   }
  ]
 ],
 "sex": [
  [
   "male",
   "Macho",
   null,
   null
  ],
  [
   "female",
   "Hembra",
   null,
   null
  ],
  [
   "unknown",
   "Por determinar",
   null,
   null
  ]
 ],
 "reproductive_status": [
  [
   "intact",
   "Entero/a (no esterilizado)",
   null,
   null
  ],
  [
   "sterilized",
   "Esterilizado/a o castrado/a",
   null,
   null
  ],
  [
   "unknown",
   "Desconocido",
   null,
   null
  ]
 ]
}
JSON;

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s.u');
        $rows = [];
        foreach (json_decode(self::DATA, true, flags: JSON_THROW_ON_ERROR) as $catalog => $items) {
            foreach ($items as $order => [$code, $name, $parent, $attributes]) {
                $rows[] = [
                    'id' => (string) Str::ulid(), 'organization_id' => null, 'catalog' => $catalog, 'code' => $code, 'name' => $name,
                    'parent_code' => $parent, 'attributes_json' => $attributes === null ? null : json_encode($attributes, JSON_UNESCAPED_UNICODE),
                    'is_active' => true, 'sort_order' => $order, 'lock_version' => 0, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('catalog_items')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        DB::table('catalog_items')->whereNull('organization_id')->delete();
    }
};
