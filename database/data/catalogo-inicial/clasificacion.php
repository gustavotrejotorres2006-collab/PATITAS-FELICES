<?php

/**
 * Catálogos de clasificación que carga `catalogo-inicial:cargar` junto con el
 * catálogo de servicios y productos (`catalogo.php`).
 *
 * - `especies`: clave (valor de `mascotas.especie`), nombre para mostrar y
 *   razas comunes en México. Cada especie incluye «Mestizo» (o su
 *   equivalente) cuando aplica y «Otra raza» para capturar texto libre.
 * - `especialidades`: especialidades de los profesionales.
 * - `marcas`: marcas de referencia del mercado mexicano.
 * - `grupos_servicio` y `grupos_productos`: categoría raíz => subcategorías
 *   (las subcategorías son las categorías que usan servicios y productos).
 * - `recategorizar`: código de producto => categoría de origen; el producto
 *   pasa a la categoría que indica `catalogo.php` solo si sigue en la de
 *   origen (si la clínica ya lo movió, se respeta).
 *
 * La carga es idempotente y no pisa ediciones: solo crea lo que falta y
 * rellena valores vacíos.
 *
 * @return array{
 *     especies: list<array{clave: string, nombre: string, mestizo: string|null, razas: list<string>}>,
 *     especialidades: list<array{nombre: string, descripcion: string}>,
 *     marcas: list<string>,
 *     grupos_servicio: array<string, list<string>>,
 *     grupos_productos: array<string, list<string>>,
 *     recategorizar: array<string, string>
 * }
 */
return [
    'especies' => [
        [
            'clave' => 'perro', 'nombre' => 'Perro', 'mestizo' => 'Mestizo',
            'razas' => [
                'Chihuahua', 'Xoloitzcuintle', 'Calupoh', 'Labrador Retriever', 'Golden Retriever', 'Pastor Alemán',
                'Pastor Belga Malinois', 'Pastor Australiano', 'Border Collie', 'Bulldog Inglés', 'Bulldog Francés',
                'Pug', 'Schnauzer miniatura', 'Schnauzer estándar', 'Poodle', 'Yorkshire Terrier', 'Shih Tzu',
                'Maltés', 'Pomerania', 'Beagle', 'Dachshund (Salchicha)', 'Bóxer', 'Rottweiler', 'Dóberman',
                'American Pit Bull Terrier', 'American Staffordshire Terrier', 'American Bully', 'Bull Terrier',
                'Husky Siberiano', 'Alaskan Malamute', 'Samoyedo', 'Akita', 'Shiba Inu', 'Chow Chow', 'Shar Pei',
                'Cocker Spaniel', 'Gran Danés', 'San Bernardo', 'Mastín Napolitano', 'Cane Corso', 'Basset Hound',
                'Bichón Frisé', 'Bichón Maltés', 'Jack Russell Terrier', 'West Highland White Terrier', 'Fox Terrier',
                'Boston Terrier', 'Pinscher miniatura', 'Pequinés', 'Lhasa Apso', 'Corgi Galés de Pembroke',
                'Weimaraner', 'Pointer', 'Dálmata', 'Galgo', 'Bloodhound',
            ],
        ],
        [
            'clave' => 'gato', 'nombre' => 'Gato', 'mestizo' => 'Doméstico de pelo corto',
            'razas' => [
                'Doméstico de pelo largo', 'Siamés', 'Persa', 'Himalayo', 'Exótico de pelo corto', 'Maine Coon',
                'Angora turco', 'Bengalí', 'Ragdoll', 'British Shorthair', 'Azul ruso', 'Esfinge (Sphynx)',
                'Scottish Fold', 'Abisinio', 'Bombay', 'Siberiano', 'Bosque de Noruega', 'Sagrado de Birmania',
                'Burmés', 'Manx',
            ],
        ],
        [
            'clave' => 'ave', 'nombre' => 'Ave de compañía', 'mestizo' => null,
            'razas' => [
                'Perico australiano', 'Ninfa (cacatúa ninfa)', 'Agapornis', 'Canario', 'Loro cabeza amarilla',
                'Loro frente blanca', 'Loro de cachete amarillo', 'Guacamaya', 'Cotorra argentina', 'Cacatúa',
                'Yaco (loro gris africano)', 'Pinzón cebra', 'Diamante de Gould', 'Paloma',
            ],
        ],
        [
            'clave' => 'gallina', 'nombre' => 'Gallo o gallina', 'mestizo' => 'Criolla',
            'razas' => [
                'Rhode Island Red', 'Leghorn', 'Plymouth Rock', 'Sussex', 'Orpington', 'Australorp', 'Brahma',
                'Cochinchina', 'Sedosa (Silkie)', 'Bantam', 'Combatiente', 'Polaca', 'Wyandotte',
            ],
        ],
        [
            'clave' => 'conejo', 'nombre' => 'Conejo', 'mestizo' => 'Mestizo',
            'razas' => [
                'Cabeza de león', 'Belier', 'Mini Lop', 'Rex', 'Mini Rex', 'Holandés', 'Enano neerlandés',
                'Angora', 'Nueva Zelanda', 'Californiano', 'Gigante de Flandes', 'Hotot',
            ],
        ],
        [
            'clave' => 'hamster', 'nombre' => 'Hámster', 'mestizo' => null,
            'razas' => ['Sirio (dorado)', 'Ruso enano de Campbell', 'Ruso enano blanco (siberiano)', 'Roborovski', 'Chino'],
        ],
        [
            'clave' => 'cobayo', 'nombre' => 'Cobayo (cuyo)', 'mestizo' => 'Mestizo',
            'razas' => ['Americano', 'Abisinio', 'Peruano', 'Teddy', 'Texel', 'Skinny'],
        ],
        [
            'clave' => 'huron', 'nombre' => 'Hurón', 'mestizo' => null,
            'razas' => ['Hurón doméstico'],
        ],
        [
            'clave' => 'tortuga', 'nombre' => 'Tortuga', 'mestizo' => null,
            'razas' => [
                'Orejas rojas', 'Casquito', 'Tortuga mapa', 'Tortuga de caja', 'Tortuga sulcata (espolonada)',
                'Tortuga de patas rojas', 'Tortuga del desierto',
            ],
        ],
        [
            'clave' => 'reptil', 'nombre' => 'Reptil', 'mestizo' => null,
            'razas' => [
                'Iguana verde', 'Gecko leopardo', 'Dragón barbudo', 'Pitón real (bola)', 'Serpiente del maíz',
                'Serpiente real', 'Boa constrictor', 'Camaleón', 'Escinco de lengua azul',
            ],
        ],
        [
            'clave' => 'pez', 'nombre' => 'Pez', 'mestizo' => null,
            'razas' => ['Carpa dorada (goldfish)', 'Betta', 'Guppy', 'Koi', 'Molly', 'Pez ángel (escalar)', 'Platy', 'Tetra neón'],
        ],
        [
            'clave' => 'caballo', 'nombre' => 'Caballo', 'mestizo' => 'Criollo',
            'razas' => [
                'Cuarto de milla', 'Azteca', 'Pura sangre inglés', 'Árabe', 'Pura raza española (andaluz)',
                'Frisón', 'Appaloosa', 'Paint Horse', 'Percherón', 'Pony', 'Mustang',
            ],
        ],
        [
            'clave' => 'burro', 'nombre' => 'Burro o mula', 'mestizo' => 'Criollo',
            'razas' => ['Mula', 'Burro miniatura', 'Burro mamut'],
        ],
        [
            'clave' => 'cerdo', 'nombre' => 'Cerdo', 'mestizo' => 'Mestizo',
            'razas' => [
                'Vietnamita (miniatura)', 'Mini pig', 'Pelón mexicano', 'Yorkshire', 'Landrace', 'Duroc',
                'Hampshire', 'Pietrain',
            ],
        ],
        [
            'clave' => 'vaca', 'nombre' => 'Vaca o toro', 'mestizo' => 'Criolla',
            'razas' => [
                'Holstein', 'Jersey', 'Suizo pardo', 'Angus', 'Hereford', 'Charolais', 'Simmental', 'Brahman',
                'Cebú', 'Beefmaster', 'Gyr', 'Limousin',
            ],
        ],
        [
            'clave' => 'cabra', 'nombre' => 'Cabra', 'mestizo' => 'Criolla',
            'razas' => ['Saanen', 'Alpina', 'Anglo nubia', 'Toggenburg', 'Boer', 'La Mancha', 'Enana nigeriana'],
        ],
        [
            'clave' => 'borrego', 'nombre' => 'Borrego', 'mestizo' => 'Criollo',
            'razas' => ['Pelibuey', 'Katahdin', 'Dorper', 'Blackbelly', 'Suffolk', 'Hampshire', 'Rambouillet', 'Dorset'],
        ],
        [
            'clave' => 'otro', 'nombre' => 'Otra especie', 'mestizo' => null,
            'razas' => [],
        ],
    ],

    'especialidades' => [
        ['nombre' => 'Medicina general', 'descripcion' => 'Consulta, diagnóstico y tratamiento de primer contacto.'],
        ['nombre' => 'Medicina preventiva', 'descripcion' => 'Vacunación, desparasitación y chequeos periódicos.'],
        ['nombre' => 'Urgencias y cuidados intensivos', 'descripcion' => 'Atención de emergencias y pacientes críticos.'],
        ['nombre' => 'Medicina interna', 'descripcion' => 'Enfermedades crónicas y de órganos internos.'],
        ['nombre' => 'Cirugía', 'descripcion' => 'Cirugía de tejidos blandos y esterilizaciones.'],
        ['nombre' => 'Anestesiología', 'descripcion' => 'Anestesia, analgesia y monitoreo transquirúrgico.'],
        ['nombre' => 'Ortopedia y traumatología', 'descripcion' => 'Fracturas, articulaciones y columna.'],
        ['nombre' => 'Dermatología', 'descripcion' => 'Piel, pelaje, alergias y oídos.'],
        ['nombre' => 'Odontología', 'descripcion' => 'Limpieza dental, extracciones y salud bucal.'],
        ['nombre' => 'Oftalmología', 'descripcion' => 'Ojos y visión.'],
        ['nombre' => 'Cardiología', 'descripcion' => 'Corazón y sistema circulatorio.'],
        ['nombre' => 'Imagenología', 'descripcion' => 'Radiografía y ultrasonido.'],
        ['nombre' => 'Laboratorio clínico', 'descripcion' => 'Análisis de sangre, orina y pruebas rápidas.'],
        ['nombre' => 'Medicina felina', 'descripcion' => 'Atención especializada en gatos.'],
        ['nombre' => 'Animales exóticos', 'descripcion' => 'Aves, reptiles, roedores y otras especies no convencionales.'],
        ['nombre' => 'Grandes especies', 'descripcion' => 'Caballos, bovinos, cerdos, cabras y borregos.'],
        ['nombre' => 'Nutrición', 'descripcion' => 'Planes de alimentación y control de peso.'],
        ['nombre' => 'Etología', 'descripcion' => 'Comportamiento y adiestramiento.'],
        ['nombre' => 'Estética canina y felina', 'descripcion' => 'Baño, corte y cuidado del pelaje.'],
    ],

    'marcas' => [
        'Nupec', 'Purina Pro Plan', 'Purina Dog Chow', 'Purina Cat Chow', 'Purina', 'Royal Canin', "Hill's",
        'Pedigree', 'Whiskas', 'Diamond Naturals', 'Inaba', 'Kong', 'Trixie', 'Fancy Pets', 'Petmate', 'Catit',
        'Hartz', 'Tidy Cats', 'Frontline', 'NexGard', 'Bravecto', 'Drontal', 'Virbac',
    ],

    'grupos_servicio' => [
        'Consulta y urgencias' => ['Consultas', 'Urgencias'],
        'Medicina preventiva' => ['Vacunación', 'Desparasitación'],
        'Diagnóstico' => ['Laboratorio clínico', 'Imagenología'],
        'Quirófano y hospitalización' => ['Cirugías', 'Odontología', 'Hospitalización'],
        'Estética' => ['Estética y baño'],
    ],

    'grupos_productos' => [
        'Alimento y premios' => ['Alimento para perro', 'Alimento para gato', 'Premios y snacks'],
        'Juguetes y diversión' => ['Juguetes'],
        'Paseo y viaje' => ['Correas, collares y arneses', 'Placas e identificación', 'Transportadoras'],
        'Hogar y descanso' => ['Camas y descanso', 'Rascadores y gimnasios', 'Platos y bebederos', 'Arena y areneros'],
        'Higiene y cuidado' => ['Higiene y aseo'],
        'Salud y bienestar' => ['Antipulgas y desparasitantes', 'Suplementos y vitaminas'],
        'Ropa y moda' => ['Ropa y accesorios'],
        'Uso clínico' => ['Medicamentos', 'Vacunas y biológicos', 'Material de curación', 'Insumos quirúrgicos'],
    ],

    'recategorizar' => [
        'TDA-ROP-002' => 'Ropa y accesorios',
        'TDA-JUG-005' => 'Juguetes',
    ],
];
