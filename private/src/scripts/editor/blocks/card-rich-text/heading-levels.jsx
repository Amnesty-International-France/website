const { addFilter } = wp.hooks;
const { createHigherOrderComponent } = wp.compose;
const { useSelect, useDispatch } = wp.data;
const { useEffect } = wp.element;

// The card title is rendered as a <p> and H1/H2 belong to the page:
// a heading typed in the card description can only be an H3 or an H4.
// Since WordPress 6.9 the heading levels are block variations (block switcher and
// sidebar) that cannot be filtered by parent block, and the levelOptions attribute is
// no longer read by the heading block: the level is brought back between H3 and H4 here.
const MIN_LEVEL = 3;
const MAX_LEVEL = 4;

const CardHeadingEdit = ({ BlockEdit, ...props }) => {
  const { attributes, setAttributes } = props;
  const { level } = attributes;
  const { __unstableMarkNextChangeAsNotPersistent: markNotPersistent } =
    useDispatch('core/block-editor');

  // A heading inserted, transformed or moved into the card starts as an H3,
  // an H5 or an H6 becomes an H4.
  useEffect(() => {
    const allowedLevel = Math.min(Math.max(level || MIN_LEVEL, MIN_LEVEL), MAX_LEVEL);
    if (allowedLevel !== level) {
      markNotPersistent?.();
      setAttributes({ level: allowedLevel });
    }
  }, [level, markNotPersistent, setAttributes]);

  return <BlockEdit {...props} />;
};

const HeadingEdit = ({ BlockEdit, ...props }) => {
  const isInCard = useSelect(
    (select) => {
      const { getBlockRootClientId, getBlockName } = select('core/block-editor');
      const parentId = getBlockRootClientId(props.clientId);
      return !!parentId && getBlockName(parentId) === 'amnesty-core/card-rich-text';
    },
    [props.clientId],
  );

  if (!isInCard) {
    return <BlockEdit {...props} />;
  }

  return <CardHeadingEdit BlockEdit={BlockEdit} {...props} />;
};

const withCardHeadingLevels = createHigherOrderComponent((BlockEdit) => {
  const WithCardHeadingLevels = (props) => {
    if (props.name !== 'core/heading') {
      return <BlockEdit {...props} />;
    }

    return <HeadingEdit BlockEdit={BlockEdit} {...props} />;
  };

  return WithCardHeadingLevels;
}, 'withCardHeadingLevels');

addFilter('editor.BlockEdit', 'amnesty-core/card-rich-text-heading-levels', withCardHeadingLevels);
