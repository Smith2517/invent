import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/app_services.dart';
import '../../core/theme/app_theme.dart';
import '../../shared/ui/components.dart';
import '../assets/asset_repository.dart';
import 'verification_repository.dart';

/// Formulario de verificación (funciona sin conexión). Mismas reglas que la web:
///  - Hallado: estado (5 oficiales; el actual del bien se acepta), y si cambian: oficina, ubicación, responsable,
///    categoría, características. PARA BAJA exige un motivo ACTIVO (condition_reason_id; no es el motivo de
///    archivamiento) y NO da de baja ni archiva el bien.
///  - No hallado: sólo observaciones; el bien no se modifica ni lleva fotos.
///  - Hasta 3 fotos de evidencia (sólo hallado); la PRIMERA pasa a ser la foto principal del bien al sincronizar (la anterior queda en la galería).
class VerifyScreen extends StatefulWidget {
  const VerifyScreen({super.key, required this.campaignId, required this.asset, this.picker, this.editOpUuid});

  final int campaignId;
  final AssetDetail asset;

  /// Edición de la verificación PENDIENTE (aún no enviada) con este op_uuid: el formulario parte de lo registrado.
  final String? editOpUuid;

  /// Inyectable en pruebas.
  final Future<PhotoInput?> Function()? picker;

  @override
  State<VerifyScreen> createState() => _VerifyScreenState();
}

class _VerifyScreenState extends State<VerifyScreen> {
  final _form = GlobalKey<FormState>();
  // Al editar, lo registrado en la verificación pendiente; si no, los datos del bien. Los campos físicos que la
  // verificación no cambió (null en el contenido) muestran el valor del bien.
  late final Map<String, dynamic> _p = widget.editOpUuid == null ? const {} : (widget.asset.pendingPayload ?? const {});
  late final _obs = TextEditingController(text: (_p['observations'] as String?) ?? '');
  late final TextEditingController _chars = TextEditingController(text: (_p['characteristics'] as String?) ?? widget.asset.characteristics ?? '');
  late bool _found = _p.isEmpty || _p['found'] == 1;
  late String? _status = (_p['asset_status'] as String?) ?? widget.asset.assetStatus;
  late int? _reason = (_p['condition_reason_id'] as int?) ?? widget.asset.conditionReasonId;
  late int? _office = (_p['office_id'] as int?) ?? widget.asset.officeId;
  late int? _location = (_p['location_id'] as int?) ?? widget.asset.locationId;
  late int? _responsible = (_p['responsible_id'] as int?) ?? widget.asset.responsibleId;
  late int? _category = (_p['category_id'] as int?) ?? widget.asset.categoryId;
  final List<PhotoInput> _photos = [];
  Map<String, List<Map<String, Object?>>> _cat = const {};
  bool _saving = false;
  String? _error;
  bool _loaded = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _loadCatalogs();
    }
  }

  Future<void> _loadCatalogs() async {
    final services = AppScope.of(context);
    final repo = services.assets;
    final cat = <String, List<Map<String, Object?>>>{};
    for (final t in ['cat_conditions', 'cat_discharge_reasons', 'cat_offices', 'cat_locations', 'cat_responsibles', 'cat_categories']) {
      cat[t] = await repo.catalog(t);
    }
    final photos = widget.editOpUuid == null ? const <PhotoInput>[] : await services.verifications.photosOf(widget.editOpUuid!);
    if (mounted) {
      setState(() {
        _cat = cat;
        _photos.addAll(photos);
      });
    }
  }

  @override
  void dispose() {
    _obs.dispose();
    _chars.dispose();
    super.dispose();
  }

  /// Toma una foto con la cámara del sistema. Cancelar no agrega nada. Sin permiso de cámara (o si la cámara falla)
  /// se avisa al usuario en vez de dejar la excepción sin tratar (hallado en el teléfono: camera_access_denied).
  Future<void> _addPhoto() async {
    PhotoInput? p;
    try {
      p = widget.picker != null
          ? await widget.picker!()
          : await () async {
              final x = await ImagePicker().pickImage(source: ImageSource.camera, maxWidth: 1600, maxHeight: 1600, imageQuality: 80);
              return x == null ? null : PhotoInput(await x.readAsBytes(), 'image/jpeg');
            }();
    } on PlatformException catch (e) {
      if (mounted) {
        setState(() => _error = e.code == 'camera_access_denied'
            ? 'La app no tiene permiso para usar la cámara. Permítalo en Ajustes > Aplicaciones > INVENT > Permisos.'
            : 'No se pudo tomar la foto (${e.code}). La verificación puede guardarse sin fotos.');
      }
      return;
    }
    if (p != null && mounted) {
      final photo = p;
      setState(() {
        _photos.add(photo);
        _error = null;
      });
    }
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) {
      // Presentación: el campo con error puede estar fuera de la vista; se avisa junto al botón Guardar
      setState(() => _error = 'Revise los campos marcados en rojo antes de guardar.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final repo = AppScope.of(context).verifications;
      final draft = VerificationDraft(
          found: _found,
          assetStatus: _found ? _status : null,
          conditionReasonId: _found && _status == VerificationRepository.paraBaja ? _reason : null,
          officeId: _found ? _office : null,
          locationId: _found ? _location : null,
          responsibleId: _found ? _responsible : null,
          categoryId: _found ? _category : null,
          characteristics: _found ? _chars.text : null,
          observations: _obs.text,
          photos: _found ? _photos : const [],
      );
      if (widget.editOpUuid != null) {
        await repo.update(widget.editOpUuid!, draft);
      } else {
        await repo.save(widget.campaignId, widget.asset.id, draft);
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(
            content: Text(widget.editOpUuid != null
                ? 'Verificación corregida en el teléfono (pendiente de sincronizar).'
                : 'Verificación guardada en el teléfono (pendiente de sincronizar).')));
        Navigator.of(context).pop(true);
      }
    } on VerificationException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final conditions = _cat['cat_conditions'] ?? const [];
    // Opciones de estado: los 5 oficiales y, si el bien tiene otro, el actual (regla web: se acepta tal cual)
    final options = <(String, String)>[
      for (final c in conditions) (c['value'] as String, c['label'] as String),
      if (widget.asset.assetStatus != null && !conditions.any((c) => c['value'] == widget.asset.assetStatus))
        (widget.asset.assetStatus!, '${widget.asset.assetStatus!.toUpperCase()} (actual)'),
    ];
    final paraBaja = _found && _status == VerificationRepository.paraBaja;
    return Scaffold(
      appBar: AppBar(title: Text('${widget.editOpUuid != null ? 'Editar' : 'Verificar'} ${widget.asset.customCode ?? ''}')),
      body: Form(
        key: _form,
        // SingleChildScrollView + Column (no ListView): todos los campos existen siempre, así Form.validate() valida
        // también los que están fuera de la pantalla (p. ej. el motivo de PARA BAJA).
        child: Column(children: [
          Expanded(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppSpace.lg),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                // 1 · Identificación
                SectionCard(
                  title: 'Identificación del bien',
                  icon: Icons.qr_code_2_rounded,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(widget.asset.customCode ?? '(sin código)',
                        style: Theme.of(context).textTheme.headlineSmall?.copyWith(color: AppColors.primary, fontFeatures: const [FontFeature.tabularFigures()])),
                    const SizedBox(height: AppSpace.xs),
                    Text(widget.asset.type ?? '', style: Theme.of(context).textTheme.titleMedium),
                  ]),
                ),
                const SizedBox(height: AppSpace.md),
                // 2 · Resultado y estado físico
                SectionCard(
                  title: 'Resultado de la constatación',
                  icon: Icons.fact_check_outlined,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    SegmentedButton<bool>(
                      key: const Key('found-toggle'),
                      segments: const [
                        ButtonSegment(value: true, label: Text('Hallado'), icon: Icon(Icons.check_circle_outline)),
                        ButtonSegment(value: false, label: Text('No hallado'), icon: Icon(Icons.help_outline)),
                      ],
                      selected: {_found},
                      onSelectionChanged: (s) => setState(() => _found = s.first),
                    ),
                    if (!_found) ...[
                      const SizedBox(height: AppSpace.md),
                      const NoticeCard(
                        tone: AppTone.neutral,
                        message: 'No hallado: se registra la constatación sin modificar el bien. No lleva fotografías.',
                      ),
                    ],
                  ]),
                ),
                if (_found) ...[
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'Estado físico',
                    icon: Icons.build_circle_outlined,
                    child: FormField<String>(
                      key: const Key('status-field'),
                      initialValue: options.any((o) => o.$1 == _status) ? _status : null,
                      validator: (v) => (_found && v == null) ? 'Seleccione el estado' : null,
                      builder: (field) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                        for (final o in options)
                          Padding(
                            padding: const EdgeInsets.only(bottom: AppSpace.sm),
                            child: _StateOption(
                              key: Key('status-${o.$1}'),
                              label: o.$2,
                              selected: _status == o.$1,
                              warning: o.$1 == VerificationRepository.paraBaja,
                              onTap: () {
                                setState(() => _status = o.$1);
                                field.didChange(o.$1);
                              },
                            ),
                          ),
                        if (field.hasError) Text(field.errorText!, style: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w500)),
                      ]),
                    ),
                  ),
                ],
                // 3 · Motivo (sólo PARA BAJA + hallado; obligatorio)
                if (paraBaja) ...[
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'Motivo de baja',
                    icon: Icons.report_outlined,
                    tone: AppTone.warning,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      DropdownButtonFormField<int>(
                        key: const Key('reason-field'),
                        // Se revalida al elegir: el aviso «Seleccione el motivo…» desaparece al seleccionar uno
                        autovalidateMode: AutovalidateMode.onUserInteraction,
                        initialValue: (_cat['cat_discharge_reasons'] ?? const []).any((r) => r['id'] == _reason) ? _reason : null,
                        isExpanded: true,
                        decoration: const InputDecoration(labelText: 'Motivo de baja (obligatorio)'),
                        items: [
                          for (final r in _cat['cat_discharge_reasons'] ?? const <Map<String, Object?>>[])
                            DropdownMenuItem(value: r['id'] as int, child: Text(r['name'] as String, overflow: TextOverflow.ellipsis)),
                        ],
                        onChanged: (v) => setState(() => _reason = v),
                        validator: (v) => v == null ? 'Seleccione el motivo de baja del estado de conservación PARA BAJA.' : null,
                      ),
                      const SizedBox(height: AppSpace.sm),
                      const Text('PARA BAJA registra el estado constatado: no da de baja ni archiva el bien.',
                          style: TextStyle(color: AppColors.warning, fontWeight: FontWeight.w600)),
                    ]),
                  ),
                ],
                if (_found) ...[
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'Datos constatados',
                    icon: Icons.place_outlined,
                    child: Column(children: [
                      _refField('Oficina', 'cat_offices', _office, (v) => _office = v),
                      _refField('Ubicación', 'cat_locations', _location, (v) => _location = v),
                      _refField('Responsable', 'cat_responsibles', _responsible, (v) => _responsible = v),
                      _refField('Categoría', 'cat_categories', _category, (v) => _category = v),
                      TextFormField(
                        key: const Key('characteristics-field'),
                        controller: _chars,
                        maxLines: 2,
                        decoration: const InputDecoration(labelText: 'Características'),
                      ),
                    ]),
                  ),
                ],
                const SizedBox(height: AppSpace.md),
                // 4 · Observaciones
                SectionCard(
                  title: 'Observaciones',
                  icon: Icons.notes_rounded,
                  child: TextFormField(
                    key: const Key('observations-field'),
                    controller: _obs,
                    maxLines: 3,
                    maxLength: VerificationRepository.maxObservations,
                    decoration: const InputDecoration(hintText: 'Opcional'),
                  ),
                ),
                // 5 · Evidencias
                if (_found) ...[
                  const SizedBox(height: AppSpace.md),
                  SectionCard(
                    title: 'Evidencias fotográficas',
                    icon: Icons.photo_camera_outlined,
                    subtitle: Text('Fotos de evidencia: ${_photos.length}/${VerificationRepository.maxPhotos}',
                        style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w700)),
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      Wrap(spacing: AppSpace.sm, runSpacing: AppSpace.sm, children: [
                        for (var i = 0; i < _photos.length; i++) _PhotoThumb(photo: _photos[i], index: i, onRemove: () => setState(() => _photos.removeAt(i))),
                        if (_photos.length < VerificationRepository.maxPhotos) _AddPhotoTile(onTap: _addPhoto),
                      ]),
                      const SizedBox(height: AppSpace.sm),
                      Text(
                        _photos.length >= VerificationRepository.maxPhotos
                            ? 'Límite de 3 fotografías alcanzado.'
                            : 'Opcional. La primera foto será la foto principal del bien (la anterior se conserva en la galería).',
                        style: Theme.of(context).textTheme.bodySmall,
                      ),
                    ]),
                  ),
                ],
              ]),
            ),
          ),
          // 6 · Acciones (fuera del desplazamiento: siempre visibles, también con el teclado abierto)
          Container(
            width: double.infinity,   // la barra de acciones ocupa todo el ancho
            decoration: const BoxDecoration(color: AppColors.surface, border: Border(top: BorderSide(color: AppColors.border))),
            padding: const EdgeInsets.fromLTRB(AppSpace.lg, AppSpace.md, AppSpace.lg, AppSpace.md),
            child: SafeArea(
              top: false,
              child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (_error != null) ...[
                  NoticeCard(key: const Key('verify-error'), tone: AppTone.danger, message: _error!),
                  const SizedBox(height: AppSpace.sm),
                ],
                Row(children: [
                  Expanded(
                    child: OutlinedButton(onPressed: _saving ? null : () => Navigator.of(context).pop(), child: const Text('Cancelar', maxLines: 1)),
                  ),
                  const SizedBox(width: AppSpace.md),
                  Expanded(
                    flex: 2,
                    child: FilledButton.icon(
                      key: const Key('verify-save'),
                      onPressed: _saving ? null : _save,
                      icon: _saving
                          ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                          : const Icon(Icons.save_rounded),
                      label: const Text('Guardar', maxLines: 1),
                    ),
                  ),
                ]),
              ]),
            ),
          ),
        ]),
      ),
    );
  }

  Widget _refField(String label, String table, int? value, void Function(int?) set) {
    final items = _cat[table] ?? const <Map<String, Object?>>[];
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpace.md),
      child: DropdownButtonFormField<int>(
        initialValue: items.any((r) => r['id'] == value) ? value : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: label),
        items: [for (final r in items) DropdownMenuItem(value: r['id'] as int, child: Text(r['name'] as String, overflow: TextOverflow.ellipsis))],
        onChanged: (v) => setState(() => set(v)),
      ),
    );
  }
}

/// Opción de estado seleccionable: icono + texto + borde (la selección no depende sólo del color).
class _StateOption extends StatelessWidget {
  const _StateOption({super.key, required this.label, required this.selected, required this.onTap, this.warning = false});

  final String label;
  final bool selected;
  final bool warning;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = warning ? AppColors.warning : AppColors.primary;
    return Semantics(
      selected: selected,
      button: true,
      child: Material(
        color: selected ? (warning ? AppColors.warningSurface : AppColors.primarySurface) : AppColors.surface,
        shape: RoundedRectangleBorder(
          borderRadius: AppRadius.control,
          side: BorderSide(color: selected ? color : AppColors.border, width: selected ? 2 : 1),
        ),
        child: InkWell(
          borderRadius: AppRadius.control,
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: AppSpace.md, vertical: 14),
            child: Row(children: [
              Icon(selected ? Icons.radio_button_checked_rounded : Icons.radio_button_off_rounded, color: selected ? color : AppColors.textMuted),
              const SizedBox(width: AppSpace.md),
              Expanded(child: Text(label, style: TextStyle(fontWeight: selected ? FontWeight.w800 : FontWeight.w600, color: AppColors.text))),
              if (selected) Icon(Icons.check_rounded, color: color),
            ]),
          ),
        ),
      ),
    );
  }
}

class _PhotoThumb extends StatelessWidget {
  const _PhotoThumb({required this.photo, required this.index, required this.onRemove});

  final PhotoInput photo;
  final int index;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    return Stack(clipBehavior: Clip.none, children: [
      ClipRRect(
        borderRadius: AppRadius.control,
        child: Image.memory(
          photo.bytes,
          width: 96,
          height: 96,
          fit: BoxFit.cover,
          gaplessPlayback: true,
          semanticLabel: 'Foto ${index + 1}',
          errorBuilder: (_, _, _) => Container(
            width: 96,
            height: 96,
            color: AppColors.neutralSurface,
            alignment: Alignment.center,
            child: Text('Foto ${index + 1}'),
          ),
        ),
      ),
      Positioned(
        top: -8,
        right: -8,
        child: Material(
          color: AppColors.surface,
          shape: const CircleBorder(side: BorderSide(color: AppColors.border)),
          child: IconButton(
            key: Key('remove-photo-$index'),
            tooltip: 'Quitar foto ${index + 1}',
            visualDensity: VisualDensity.compact,
            icon: const Icon(Icons.close_rounded, size: 18, color: AppColors.danger),
            onPressed: onRemove,
          ),
        ),
      ),
    ]);
  }
}

class _AddPhotoTile extends StatelessWidget {
  const _AddPhotoTile({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      key: const Key('add-photo'),
      color: AppColors.primarySurface,
      shape: RoundedRectangleBorder(borderRadius: AppRadius.control, side: const BorderSide(color: AppColors.secondary)),
      child: InkWell(
        borderRadius: AppRadius.control,
        onTap: onTap,
        child: const SizedBox(
          width: 96,
          height: 96,
          child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(Icons.add_a_photo_outlined, color: AppColors.secondary),
            SizedBox(height: 4),
            Text('Agregar', style: TextStyle(color: AppColors.secondary, fontWeight: FontWeight.w700)),
          ]),
        ),
      ),
    );
  }
}
